<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Currency;
use App\Models\Category;
use App\Models\Attendance;
use App\Models\FingerprintTemplate;
use App\Models\PayrollPolicy;
use App\Models\SaasSetting;
use App\Models\SubscriptionPlan;
use App\Models\TenantModule;
use App\Services\AfisService;
use App\Support\PayrollJurisdiction;
use App\Support\SaasModules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Carbon\Carbon;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

class AuthController extends Controller
{
    public function showRegister()
    {
        if (Auth::check()) {
            return redirect('/');
        }
        $plans = SubscriptionPlan::with('features')
            ->where('is_active', true)
            ->orderBy('price_ugx')
            ->get();
        $modules = SaasModules::allWithPricing();
        $usdExchangeRate = SaasSetting::usdExchangeRateUgx();
        $annualDiscountPct = SaasSetting::annualDiscountPercent();
        $countries = PayrollJurisdiction::all();

        return view('auth.register', compact('plans', 'modules', 'usdExchangeRate', 'annualDiscountPct', 'countries'));
    }

    public function register(Request $request)
    {
        $registerThrottleKey = 'register|' . $request->ip();
        if (RateLimiter::tooManyAttempts($registerThrottleKey, 10)) {
            $seconds = RateLimiter::availableIn($registerThrottleKey);
            return back()->withErrors([
                'email' => "Too many registration attempts. Please try again in {$seconds} seconds.",
            ])->withInput($request->except('password', 'password_confirmation'));
        }
        RateLimiter::hit($registerThrottleKey, 600);

        $validModuleKeys = array_keys(SaasModules::catalog());

        $request->validate([
            'shop_name' => 'required|string|max:191',
            'business_name' => 'nullable|string|max:191',
            'business_type' => 'nullable|in:retail,restaurant,hotel',
            'plan_id' => 'nullable|required_without:modules|exists:subscription_plans,id',
            'modules' => 'nullable|required_without:plan_id|array|min:1',
            'modules.*' => ['string', Rule::in($validModuleKeys)],
            'billing_cycle' => 'nullable|in:monthly,annual',
            'country_code' => ['required', Rule::in(PayrollJurisdiction::codes())],
            'name' => 'required|string|max:191',
            'email' => 'required|string|email|max:191|unique:users',
            'password' => 'required|string|min:6|confirmed',
            'phone' => 'nullable|string|max:20',
            'location' => 'nullable|string|max:191',
        ]);

        $selectedModules = array_values(array_unique((array) ($request->input('modules') ?? [])));
        $billingCycle = $request->input('billing_cycle', 'monthly') === 'annual' ? 'annual' : 'monthly';
        $businessType = $request->input('business_type');
        $plan = null;
        $totalUsd = 0.0;
        $totalUgx = 0.0;
        $pendingBillUgx = 0.0;

        if (!empty($selectedModules)) {
            if (in_array('hotel', $selectedModules, true)) {
                $businessType = 'hotel';
                $plan = SubscriptionPlan::where('slug', 'hotel-pro')->first()
                    ?: SubscriptionPlan::where('business_type', 'hotel')->first();
            } elseif (in_array('restaurant', $selectedModules, true)) {
                $businessType = 'restaurant';
                $plan = SubscriptionPlan::where('slug', 'restaurant-only')->first()
                    ?: SubscriptionPlan::where('business_type', 'restaurant')->first();
            } else {
                $businessType = 'retail';
                $plan = SubscriptionPlan::where('slug', 'retail-basic')->first()
                    ?: SubscriptionPlan::where('business_type', 'retail')->first();
            }

            $modulePrices = SaasSetting::modulePricesUsd();
            $rate = SaasSetting::usdExchangeRateUgx();
            foreach ($selectedModules as $modKey) {
                $totalUsd += (float) ($modulePrices[$modKey] ?? 0.0);
            }
            $totalUsd = round($totalUsd, 2);
            $totalUgx = round($totalUsd * $rate, 2);

            if ($billingCycle === 'annual') {
                $discountPct = SaasSetting::annualDiscountPercent();
                $annualUsd = round(($totalUsd * 12) * (1 - ($discountPct / 100)), 2);
                $pendingBillUgx = round($annualUsd * $rate, 2);
            }
        } else {
            $plan = SubscriptionPlan::findOrFail($request->plan_id);
            if ($businessType && $plan->business_type !== $businessType) {
                return back()->withErrors(['plan_id' => 'Selected plan does not match the chosen business type.'])->withInput();
            }
            $businessType = $plan->business_type;
            $totalUgx = (float) $plan->price_ugx;
            $totalUsd = round($totalUgx / SaasSetting::usdExchangeRateUgx(), 2);
        }

        $country = PayrollJurisdiction::get($request->country_code);

        DB::beginTransaction();
        try {
            // Create tenant with country locked at registration
            $tenant = Tenant::create([
                'name' => $request->shop_name,
                'business_name' => $request->business_name,
                'phone' => $request->phone,
                'location' => $request->location,
                'country_code' => $country['code'],
                'business_type' => $businessType,
                'current_plan_id' => $plan?->id,
                'monthly_fee_usd' => $totalUsd,
                'monthly_fee_ugx' => $totalUgx,
                'pending_bill_ugx' => $pendingBillUgx,
                'selected_modules' => !empty($selectedModules) ? $selectedModules : null,
                'billing_cycle' => $billingCycle,
                'subscription_status' => 'trial',
                'subscription_package' => !empty($selectedModules) ? ($billingCycle === 'annual' ? 'modular-annual' : 'modular') : ($plan?->slug ?? 'retail-basic'),
                'subscription_ends_at' => Carbon::now()->addDays(14),
            ]);

            if (!empty($selectedModules)) {
                $modulePrices = SaasSetting::modulePricesUsd();
                foreach ($selectedModules as $modKey) {
                    TenantModule::create([
                        'tenant_id' => $tenant->id,
                        'module_key' => $modKey,
                        'price_usd' => (float) ($modulePrices[$modKey] ?? 0.0),
                        'is_enabled' => true,
                    ]);
                }
            }

            // Create admin user
            $user = User::create([
                'tenant_id' => $tenant->id,
                'name' => $request->name,
                'email' => $request->email,
                'password' => Hash::make($request->password),
                'role' => 'admin',
            ]);

            // Create locked base currency derived exclusively from the chosen country
            Currency::create([
                'tenant_id' => $tenant->id,
                'code' => $country['currency_code'],
                'symbol' => $country['currency_symbol'],
                'exchange_rate' => 1.0000,
                'is_base' => true,
            ]);

            // Initialize country-specific statutory payroll rules
            PayrollPolicy::forTenant($tenant->id);

            // Pre-install default categories so Food (KOT) vs Drinks (Direct) are ready
            foreach ([
                ['name' => 'Food', 'description' => 'Meals and kitchen dishes (prints Food KOT).'],
                ['name' => 'Drinks & Beverages', 'description' => 'Soft drinks, water, and juices (direct receipt, no KOT).'],
                ['name' => 'Alcohol & Bar', 'description' => 'Beers, wines, spirits, and bar items (no KOT).'],
                ['name' => 'Snacks & Pastry', 'description' => 'Light snacks, cakes, and pastries.'],
                ['name' => 'General', 'description' => 'General store items.'],
            ] as $defaultCat) {
                Category::firstOrCreate(
                    ['tenant_id' => $tenant->id, 'name' => $defaultCat['name']],
                    ['description' => $defaultCat['description']]
                );
            }

            // Create default Main Branch for new tenant
            $branch = \App\Models\Branch::create([
                'tenant_id' => $tenant->id,
                'name' => 'Main Branch',
                'code' => 'MAIN',
                'address' => $request->location ?? 'Headquarters',
                'phone' => $request->phone,
                'is_active' => true,
            ]);

            // Link admin user to the default branch
            $user->update(['branch_id' => $branch->id]);

            DB::commit();

            Auth::login($user);

            return redirect('/')->with('success', 'Registration successful! Welcome to Luxeshop.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->withErrors(['error' => 'Registration failed: ' . $e->getMessage()])->withInput();
        }
    }

    public function showLogin()
    {
        if (Auth::check()) {
            return redirect('/');
        }

        $candidateProducts = \App\Models\Product::withoutGlobalScopes()
            ->with([
                'tenant.currencies' => fn ($q) => $q->where('is_base', true),
                'tenant.branches' => fn ($q) => $q->where('is_active', true)->orderBy('id'),
                'branch',
            ])
            ->whereNotNull('image_path')
            ->where('image_path', '!=', '')
            ->where('is_active', true)
            ->latest()
            ->take(60)
            ->get();

        // Interleave products across all clients (round-robin) so every tenant is represented
        $groups = $candidateProducts->groupBy('tenant_id')->values();
        $sliderProducts = collect();
        $pass = 0;
        while ($sliderProducts->count() < 12) {
            $addedInPass = false;
            foreach ($groups as $group) {
                $item = $group->get($pass);
                if ($item) {
                    $sliderProducts->push($item);
                    $addedInPass = true;
                    if ($sliderProducts->count() >= 12) {
                        break;
                    }
                }
            }
            if (!$addedInPass) {
                break;
            }
            $pass++;
        }

        return view('auth.login', compact('sliderProducts'));
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|string|email',
            'password' => 'required|string',
        ]);

        $throttleKey = Str::lower($request->input('email')) . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            return back()->withErrors([
                'email' => "Security Lockout: Too many failed login attempts. Please wait {$seconds} seconds before trying again.",
            ])->onlyInput('email');
        }

        $request->session()->forget([
            'tenant_id',
            'impersonating_from_saas',
            'original_superadmin_id',
            'impersonated_tenant_name',
        ]);

        if (Auth::attempt($credentials, $request->has('remember'))) {
            RateLimiter::clear($throttleKey);
            $request->session()->regenerate();
            $request->session()->forget('url.intended');
            if (Auth::user()?->tenant_id) {
                session(['tenant_id' => Auth::user()->tenant_id]);
            }
            return redirect('/');
        }

        RateLimiter::hit($throttleKey, 60);

        return back()->withErrors([
            'email' => 'The provided credentials do not match our records.',
        ])->onlyInput('email');
    }

    public function loginWithFingerprint(Request $request, AfisService $afis)
    {
        $throttleKey = 'fp-login|' . $request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 10)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            return response()->json([
                'message' => "Security Lockout: Too many failed fingerprint attempts. Wait {$seconds} seconds.",
            ], 429);
        }

        $data = $request->validate([
            'email' => 'nullable|string|email',
            'image_base64' => 'nullable|string',
            'fingerprint_image' => 'nullable|file|mimes:png,bmp,jpg,jpeg,webp|max:4096',
            'remember' => 'nullable|boolean',
            'dpi' => 'nullable|integer|min:100|max:1200',
        ]);

        $imageBase64 = $this->resolveFingerprintBase64($request, $data);
        if (!$imageBase64) {
            return response()->json(['message' => 'Fingerprint scan is required.'], 422);
        }

        $templatesQuery = FingerprintTemplate::where('is_revoked', false);
        if ($request->filled('email')) {
            $emailUser = User::withoutGlobalScopes()
                ->where('email', $request->input('email'))
                ->first();
            if (!$emailUser) {
                return response()->json(['message' => 'No active fingerprint linked to that email.'], 401);
            }
            $templatesQuery->where('user_id', $emailUser->id);
        }

        $templates = $templatesQuery->get();
        if ($templates->isEmpty()) {
            return response()->json(['message' => 'No active enrolled fingerprints found for login.'], 401);
        }

        $result = $this->identifyFromTemplates($afis, $imageBase64, (int) ($data['dpi'] ?? 512), $templates);
        if ($result['error'] !== null) {
            return response()->json(['message' => $result['error']], 503);
        }

        if (!$result['matched']) {
            RateLimiter::hit($throttleKey, 60);
            return response()->json([
                'decision' => 'NO_MATCH',
                'score' => $result['score'],
                'message' => 'Fingerprint not recognized or access revoked.',
            ], 401);
        }

        $matched = $result['matched'];
        if (!$matched->allow_system_login || !$matched->user_id) {
            return response()->json([
                'decision' => 'CHECKIN_ONLY',
                'message' => "System login is disabled for {$matched->person_name}. Use 'Office Check-In / Out (No Login)' to record attendance.",
            ], 403);
        }

        $user = User::withoutGlobalScopes()->with('tenant')->find($matched->user_id);
        if (!$user) {
            return response()->json(['message' => 'Matched user account could not be found.'], 401);
        }

        if ($user->role !== 'superadmin' && $user->tenant && $user->tenant->subscription_status === 'suspended') {
            return response()->json(['message' => 'Your organization account is suspended. Please contact your administrator.'], 403);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->forget([
            'tenant_id',
            'impersonating_from_saas',
            'original_superadmin_id',
            'impersonated_tenant_name',
        ]);

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        $request->session()->forget('url.intended');
        if ($user->tenant_id) {
            session(['tenant_id' => $user->tenant_id]);
        }

        if ($user->role !== 'superadmin') {
            $this->recordFingerprintShiftStart($matched, $user);
        }

        return response()->json([
            'decision' => 'MATCH',
            'score' => $result['score'],
            'user_name' => $user->name,
            'message' => "Welcome {$user->name}! Signed in and shift started.",
            'redirect' => url('/'),
        ]);
    }

    public function showFingerprintKiosk(Request $request)
    {
        $user = auth()->user();
        $tenant = $user?->tenant;
        $today = Carbon::today()->toDateString();

        $recentPunches = collect();
        if ($user && $user->tenant_id) {
            $recentPunches = Attendance::withoutGlobalScopes()
                ->with(['user', 'fingerprintTemplate'])
                ->where('tenant_id', $user->tenant_id)
                ->where('date', $today)
                ->whereNotNull('check_in')
                ->orderByDesc('updated_at')
                ->limit(12)
                ->get();
        }

        return view('attendance.kiosk', [
            'tenantName' => $tenant?->name ?? config('app.name', 'Luxeshop'),
            'tenantLogo' => $tenant?->logo,
            'branchName' => $user?->branch?->name,
            'brandColor' => $tenant?->brand_color ?? '#8b5cf6',
            'officeHoursLabel' => Attendance::officeHoursLabel(),
            'timezone' => config('app.timezone'),
            'isLoggedIn' => (bool) $user,
            'recentPunches' => $recentPunches,
        ]);
    }

    public function fingerprintCheckInOnly(Request $request, AfisService $afis)
    {
        $throttleKey = 'fp-checkin|' . $request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 20)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            return response()->json([
                'message' => "Too many attempts. Please wait {$seconds} seconds.",
            ], 429);
        }

        $data = $request->validate([
            'image_base64' => 'nullable|string',
            'fingerprint_image' => 'nullable|file|mimes:png,bmp,jpg,jpeg,webp|max:4096',
            'dpi' => 'nullable|integer|min:100|max:1200',
            'kiosk_cooldown_seconds' => 'nullable|integer|min:0|max:3600',
        ]);

        $imageBase64 = $this->resolveFingerprintBase64($request, $data);
        if (!$imageBase64) {
            return response()->json(['message' => 'Fingerprint scan is required.'], 422);
        }

        $templatesQuery = FingerprintTemplate::where('is_revoked', false);
        if (auth()->check() && auth()->user()->role !== 'superadmin' && auth()->user()->tenant_id) {
            $templatesQuery->where('tenant_id', auth()->user()->tenant_id);
        }

        $templates = $templatesQuery->get();
        if ($templates->isEmpty()) {
            return response()->json(['message' => 'No active fingerprints enrolled yet.'], 404);
        }

        $result = $this->identifyFromTemplates($afis, $imageBase64, (int) ($data['dpi'] ?? 512), $templates);
        if ($result['error'] !== null) {
            return response()->json(['message' => $result['error']], 503);
        }

        if (!$result['matched']) {
            RateLimiter::hit($throttleKey, 60);
            return response()->json([
                'decision' => 'NO_MATCH',
                'score' => $result['score'],
                'message' => 'Fingerprint not recognized or access revoked.',
            ], 401);
        }

        RateLimiter::clear($throttleKey);
        $matched = $result['matched'];
        $now = Carbon::now();
        $today = $now->toDateString();
        $nowTime = $now->toTimeString();

        $attendance = Attendance::withoutGlobalScopes()
            ->where('date', $today)
            ->where(function ($q) use ($matched) {
                if ($matched->user_id) {
                    $q->where('user_id', $matched->user_id)
                        ->orWhere('fingerprint_template_id', $matched->id);
                } else {
                    $q->where('fingerprint_template_id', $matched->id);
                }
            })
            ->first();

        if (!$attendance) {
            $attendance = Attendance::create([
                'tenant_id' => $matched->tenant_id,
                'branch_id' => $matched->branch_id,
                'user_id' => $matched->user_id,
                'fingerprint_template_id' => $matched->id,
                'date' => $today,
                'check_in' => $nowTime,
                'status' => Attendance::resolveCheckInStatus($now),
                'clock_in_method' => 'fingerprint',
                'shift_started_at' => $now,
            ]);

            return response()->json([
                'status' => 'checked_in',
                'attendance_status' => $attendance->status,
                'clock_in_method' => $attendance->clock_in_method,
                'person_name' => $matched->person_name,
                'check_in' => $attendance->check_in,
                'score' => $result['score'],
                'message' => "Checked in: {$matched->person_name} at {$nowTime} (Attendance only — no system login).",
            ]);
        }

        if (!$attendance->check_in) {
            $method = $attendance->premise_verified_at ? 'qr+fingerprint' : 'fingerprint';
            $attendance->update([
                'fingerprint_template_id' => $matched->id,
                'check_in' => $nowTime,
                'status' => Attendance::resolveCheckInStatus($now),
                'clock_in_method' => $method,
                'shift_started_at' => $attendance->shift_started_at ?? $now,
            ]);

            $verifiedNote = $attendance->premise_verified_at ? 'Premise QR + Fingerprint verified' : 'Attendance only — no system login';

            return response()->json([
                'status' => 'checked_in',
                'attendance_status' => $attendance->status,
                'clock_in_method' => $method,
                'person_name' => $matched->person_name,
                'check_in' => $attendance->check_in,
                'score' => $result['score'],
                'message' => "Checked in: {$matched->person_name} at {$nowTime} ({$verifiedNote}).",
            ]);
        }

        if (!$attendance->check_out) {
            $checkInAt = Carbon::parse($today . ' ' . $attendance->check_in, $now->getTimezone());
            $cooldownSec = (int) ($data['kiosk_cooldown_seconds'] ?? 0);
            if ($cooldownSec > 0 && $checkInAt->diffInSeconds($now, false) < $cooldownSec) {
                return response()->json([
                    'status' => 'cooldown',
                    'attendance_status' => $attendance->status,
                    'clock_in_method' => $attendance->clock_in_method,
                    'person_name' => $matched->person_name,
                    'check_in' => $attendance->check_in,
                    'score' => $result['score'],
                    'message' => "{$matched->person_name} just checked in at {$attendance->check_in}. Lift your finger — next staff member may scan.",
                ]);
            }

            $hoursWorked = round(max(0, $checkInAt->diffInMinutes($now)) / 60, 2);

            $attendance->update([
                'fingerprint_template_id' => $matched->id,
                'check_out' => $nowTime,
                'clock_out_method' => 'fingerprint',
                'hours_worked' => $hoursWorked,
            ]);

            return response()->json([
                'status' => 'checked_out',
                'attendance_status' => $attendance->status,
                'clock_in_method' => $attendance->clock_in_method,
                'person_name' => $matched->person_name,
                'check_in' => $attendance->check_in,
                'check_out' => $attendance->check_out,
                'hours_worked' => $hoursWorked,
                'score' => $result['score'],
                'message' => "Checked out: {$matched->person_name} at {$nowTime} ({$hoursWorked} hrs in office).",
            ]);
        }

        return response()->json([
            'status' => 'already_completed',
            'person_name' => $matched->person_name,
            'check_in' => $attendance->check_in,
            'check_out' => $attendance->check_out,
            'hours_worked' => $attendance->hours_worked,
            'message' => "{$matched->person_name} already checked in and checked out today.",
        ]);
    }

    private function resolveFingerprintBase64(Request $request, array $data): ?string
    {
        if (!empty($data['image_base64'])) {
            return $data['image_base64'];
        }

        if ($request->hasFile('fingerprint_image')) {
            return base64_encode(file_get_contents($request->file('fingerprint_image')->getRealPath()));
        }

        return null;
    }

    private function identifyFromTemplates(AfisService $afis, string $imageBase64, int $dpi, $templates): array
    {
        try {
            $extracted = $afis->extract($imageBase64, $dpi);
            $probeBase64 = data_get($extracted, 'template.template_base64');
            $identifyResult = $afis->identify($probeBase64, $templates->map(fn ($t) => [
                'id' => (string) $t->id,
                'template_base64' => $t->template_base64,
            ])->all());
        } catch (Throwable $e) {
            return ['matched' => null, 'score' => 0, 'error' => 'AFIS service unavailable: ' . $e->getMessage()];
        }

        $score = data_get($identifyResult, 'best_match.score', 0);
        if (data_get($identifyResult, 'best_match.decision') !== 'MATCH') {
            return ['matched' => null, 'score' => $score, 'error' => null];
        }

        $matched = $templates->firstWhere('id', (int) data_get($identifyResult, 'best_match.id'));

        return ['matched' => $matched, 'score' => $score, 'error' => null];
    }

    private function recordFingerprintShiftStart(FingerprintTemplate $matched, User $user): void
    {
        $now = Carbon::now();
        $today = $now->toDateString();
        $nowTime = $now->toTimeString();

        $attendance = Attendance::withoutGlobalScopes()
            ->where('date', $today)
            ->where('user_id', $user->id)
            ->first();

        if (!$attendance) {
            Attendance::create([
                'tenant_id' => $user->tenant_id,
                'branch_id' => $matched->branch_id ?? $user->branch_id,
                'user_id' => $user->id,
                'fingerprint_template_id' => $matched->id,
                'date' => $today,
                'check_in' => $nowTime,
                'status' => Attendance::resolveCheckInStatus($now),
                'clock_in_method' => 'fingerprint',
                'shift_started_at' => $now,
            ]);
            return;
        }

        $updates = [
            'fingerprint_template_id' => $matched->id,
            'shift_started_at' => $attendance->shift_started_at ?? $now,
        ];
        if (!$attendance->check_in) {
            $updates['check_in'] = $nowTime;
            $updates['status'] = Attendance::resolveCheckInStatus($now);
            $updates['clock_in_method'] = $attendance->premise_verified_at ? 'qr+fingerprint' : 'fingerprint';
        }
        $attendance->update($updates);
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login');
    }

    public function showPasswordChangeForm()
    {
        return view('auth.password');
    }

    public function changePassword(Request $request)
    {
        $request->validate([
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:6|confirmed',
        ]);

        $user = auth()->user();

        if (!Hash::check($request->current_password, $user->password)) {
            return back()->withErrors(['current_password' => 'The current password you entered is incorrect.']);
        }

        $user->update([
            'password' => Hash::make($request->new_password),
        ]);

        return redirect()->back()->with('success', 'Your password has been changed successfully!');
    }

    public function toggleAttendance(Request $request)
    {
        $user = auth()->user();
        $today = Carbon::today()->toDateString();
        $nowTime = Carbon::now()->toTimeString();

        // Check if user has checked in today already
        $attendance = \App\Models\Attendance::where('user_id', $user->id)
            ->where('date', $today)
            ->first();

        if (!$attendance) {
            // Check-in
            // Determine status using configured official office open time (7:00 AM EAT)
            $status = \App\Models\Attendance::resolveCheckInStatus(Carbon::now());
            
            \App\Models\Attendance::create([
                'tenant_id' => $user->tenant_id,
                'user_id' => $user->id,
                'date' => $today,
                'check_in' => $nowTime,
                'status' => $status,
            ]);

            return redirect()->back()->with('success', 'Checked in successfully at ' . $nowTime . ' (Status: ' . ucfirst($status) . ').');
        } elseif (!$attendance->check_out) {
            // Check-out
            $attendance->update([
                'check_out' => $nowTime,
            ]);
            return redirect()->back()->with('success', 'Checked out successfully at ' . $nowTime . '.');
        } else {
            return redirect()->back()->withErrors(['error' => 'You have already checked in and checked out for today.']);
        }
    }

    public function completeOnboarding(Request $request)
    {
        $user = auth()->user();
        if ($user) {
            $user->forceFill(['onboarding_completed_at' => Carbon::now()])->save();
        }

        return response()->json([
            'ok' => true,
            'completed_at' => $user?->onboarding_completed_at?->toIso8601String(),
        ]);
    }

    public function resetOnboarding(Request $request)
    {
        $user = auth()->user();
        if ($user) {
            $user->forceFill(['onboarding_completed_at' => null])->save();
        }

        return response()->json(['ok' => true]);
    }
}
