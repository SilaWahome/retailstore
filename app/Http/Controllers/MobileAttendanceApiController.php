<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\AttendanceScanLog;
use App\Models\Branch;
use App\Models\Currency;
use App\Models\EmployeePayrollProfile;
use App\Models\Expense;
use App\Models\Sale;
use App\Models\User;
use App\Support\FinancialAccounting;
use App\Support\ServerAttribution;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class MobileAttendanceApiController extends Controller
{
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|string|email',
            'password' => 'required|string',
        ]);

        $throttleKey = 'mobile-login|' . Str::lower($credentials['email']) . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 10)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return response()->json([
                'message' => "Too many failed login attempts. Please wait {$seconds} seconds.",
            ], 429);
        }

        $user = User::withoutGlobalScopes()
            ->with(['tenant', 'branch'])
            ->where('email', $credentials['email'])
            ->first();

        if (!$user || !Hash::check($credentials['password'], $user->password)) {
            RateLimiter::hit($throttleKey, 60);

            return response()->json([
                'message' => 'Invalid email or password.',
            ], 401);
        }

        if ($user->role !== 'superadmin' && $user->tenant && $user->tenant->subscription_status === 'suspended') {
            return response()->json([
                'message' => 'Your organization account is suspended.',
            ], 403);
        }

        RateLimiter::clear($throttleKey);

        $plainToken = Str::random(60);
        $user->mobile_api_token = hash('sha256', $plainToken);
        $user->save();

        return response()->json([
            'token' => $plainToken,
            ...$this->buildAttendancePayload($user),
        ]);
    }

    public function me(Request $request)
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json($this->buildAttendancePayload($user));
    }

    public function logout(Request $request)
    {
        /** @var User $user */
        $user = $request->user();
        $user->mobile_api_token = null;
        $user->save();

        return response()->json([
            'message' => 'Signed out successfully.',
        ]);
    }

    public function qrScan(Request $request)
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'qr_token' => 'nullable|string|max:500',
            'qr_payload' => 'nullable|string|max:500',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
        ]);

        $token = Branch::extractQrTokenFromPayload($data['qr_token'] ?? $data['qr_payload'] ?? '');
        if ($token === '') {
            return response()->json([
                'message' => 'QR code token is required.',
            ], 422);
        }

        $branch = Branch::where('qr_token', $token)->where('is_active', true)->first();
        if (!$branch) {
            return response()->json([
                'message' => 'Invalid or inactive store QR code.',
            ], 404);
        }

        if ($user->role !== 'superadmin' && $branch->tenant_id !== $user->tenant_id) {
            return response()->json([
                'message' => 'This store QR code belongs to a different organization.',
            ], 403);
        }

        if ($branch->latitude === null || $branch->longitude === null) {
            return response()->json([
                'message' => 'Shop GPS location has not been pinned yet by an admin.',
            ], 422);
        }

        $lat = (float) $data['latitude'];
        $lng = (float) $data['longitude'];
        $distance = $branch->distanceMetersFrom($lat, $lng);
        $allowedRadius = (int) ($branch->geofence_radius_meters ?: 100);

        if ($distance === null || $distance > $allowedRadius) {
            AttendanceScanLog::create([
                'tenant_id' => $branch->tenant_id,
                'branch_id' => $branch->id,
                'user_id' => $user->id,
                'action' => 'rejected_outside_geofence',
                'latitude' => $lat,
                'longitude' => $lng,
                'distance_meters' => $distance,
                'within_geofence' => false,
                'ip_address' => $request->ip(),
                'notes' => "Mobile APK scan {$distance}m away (max {$allowedRadius}m).",
            ]);

            return response()->json([
                'status' => 'rejected_outside_geofence',
                'within_geofence' => false,
                'branch_name' => $branch->name,
                'distance_meters' => $distance,
                'allowed_radius_meters' => $allowedRadius,
                'message' => "Scan rejected: you are {$distance}m away from {$branch->name} (allowed radius: {$allowedRadius}m).",
            ], 403);
        }

        $today = Carbon::today()->toDateString();
        $now = Carbon::now();
        $nowTime = $now->toTimeString();

        $attendance = Attendance::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->where('date', $today)
            ->first();

        if (!$attendance) {
            $attendance = Attendance::create([
                'tenant_id' => $branch->tenant_id,
                'branch_id' => $branch->id,
                'premise_branch_id' => $branch->id,
                'user_id' => $user->id,
                'date' => $today,
                'check_in' => null,
                'status' => 'premise_verified',
                'premise_verified_at' => $now,
                'clock_in_lat' => $lat,
                'clock_in_lng' => $lng,
                'clock_in_distance_m' => $distance,
                'clock_in_within_geofence' => true,
            ]);

            AttendanceScanLog::create([
                'tenant_id' => $branch->tenant_id,
                'branch_id' => $branch->id,
                'user_id' => $user->id,
                'action' => 'premise_verified',
                'latitude' => $lat,
                'longitude' => $lng,
                'distance_meters' => $distance,
                'within_geofence' => true,
                'ip_address' => $request->ip(),
                'notes' => 'Mobile APK QR premise verification — awaiting fingerprint scan.',
            ]);

            return response()->json([
                'status' => 'premise_verified',
                'within_geofence' => true,
                'requires_fingerprint' => true,
                'branch_name' => $branch->name,
                'distance_meters' => $distance,
                'premise_verified_at' => $attendance->premise_verified_at?->toDateTimeString(),
                'message' => "On-premise arrival verified at {$branch->name} ({$distance}m from shop pin). Now scan your fingerprint on the desk scanner to register your attendance.",
            ]);
        }

        if (!$attendance->check_in) {
            $attendance->update([
                'branch_id' => $attendance->branch_id ?? $branch->id,
                'premise_branch_id' => $branch->id,
                'premise_verified_at' => $now,
                'clock_in_lat' => $lat,
                'clock_in_lng' => $lng,
                'clock_in_distance_m' => $distance,
                'clock_in_within_geofence' => true,
            ]);

            AttendanceScanLog::create([
                'tenant_id' => $branch->tenant_id,
                'branch_id' => $branch->id,
                'user_id' => $user->id,
                'action' => 'premise_verified',
                'latitude' => $lat,
                'longitude' => $lng,
                'distance_meters' => $distance,
                'within_geofence' => true,
                'ip_address' => $request->ip(),
                'notes' => 'Mobile APK QR premise re-verified — awaiting fingerprint scan.',
            ]);

            return response()->json([
                'status' => 'premise_verified',
                'within_geofence' => true,
                'requires_fingerprint' => true,
                'branch_name' => $branch->name,
                'distance_meters' => $distance,
                'premise_verified_at' => $attendance->premise_verified_at?->toDateTimeString(),
                'message' => "On-premise arrival verified at {$branch->name} ({$distance}m from shop pin). Scan your fingerprint on the desk scanner to register your attendance.",
            ]);
        }

        if (!$attendance->check_out) {
            $checkInAt = Carbon::parse($today . ' ' . $attendance->check_in);
            $hoursWorked = round(max(0, $checkInAt->diffInMinutes($now)) / 60, 2);

            $attendance->update([
                'check_out' => $nowTime,
                'clock_out_method' => 'qr',
                'clock_out_lat' => $lat,
                'clock_out_lng' => $lng,
                'clock_out_distance_m' => $distance,
                'clock_out_within_geofence' => true,
                'hours_worked' => $hoursWorked,
            ]);

            AttendanceScanLog::create([
                'tenant_id' => $branch->tenant_id,
                'branch_id' => $branch->id,
                'user_id' => $user->id,
                'action' => 'clock_out',
                'latitude' => $lat,
                'longitude' => $lng,
                'distance_meters' => $distance,
                'within_geofence' => true,
                'ip_address' => $request->ip(),
                'notes' => "Mobile APK QR Clock-Out ({$hoursWorked} hrs worked).",
            ]);

            return response()->json([
                'status' => 'clocked_out',
                'within_geofence' => true,
                'branch_name' => $branch->name,
                'distance_meters' => $distance,
                'check_in' => $attendance->check_in,
                'check_out' => $attendance->check_out,
                'hours_worked' => $hoursWorked,
                'message' => "Clocked out at {$branch->name}. Hours in office: {$hoursWorked} hrs.",
            ]);
        }

        return response()->json([
            'status' => 'already_completed',
            'within_geofence' => true,
            'branch_name' => $branch->name,
            'check_in' => $attendance->check_in,
            'check_out' => $attendance->check_out,
            'hours_worked' => $attendance->hours_worked,
            'message' => 'Already clocked in and clocked out for today.',
        ]);
    }

    private function buildAttendancePayload(User $user): array
    {
        $now = Carbon::now();
        $today = $now->toDateString();
        $todayStart = $now->copy()->startOfDay();
        $todayEnd = $now->copy()->endOfDay();
        $monthStart = $now->copy()->startOfMonth();
        $monthEnd = $now->copy()->endOfMonth();

        $tenantId = $user->tenant_id ? (int) $user->tenant_id : null;
        $baseCurrency = $tenantId ? Currency::activeForTenant($tenantId) : null;
        $currencySymbol = $baseCurrency?->symbol ?: ($baseCurrency?->code ?: 'UGX');

        $todayAttendance = Attendance::withoutGlobalScopes()
            ->with('branch')
            ->where('user_id', $user->id)
            ->where('date', $today)
            ->first();

        $recentScans = AttendanceScanLog::with('branch')
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->limit(15)
            ->get()
            ->map(fn (AttendanceScanLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'branch_name' => $log->branch?->name,
                'within_geofence' => $log->within_geofence,
                'distance_meters' => $log->distance_meters,
                'notes' => $log->notes,
                'scanned_at' => $log->created_at?->toDateTimeString(),
            ])
            ->values()
            ->all();

        $attendanceLogs = Attendance::withoutGlobalScopes()
            ->with('branch')
            ->where('user_id', $user->id)
            ->orderByDesc('date')
            ->limit(30)
            ->get()
            ->map(fn (Attendance $att) => [
                'id' => $att->id,
                'date' => $att->date,
                'branch_name' => $att->branch?->name,
                'check_in' => $att->check_in,
                'check_out' => $att->check_out,
                'hours_worked' => $att->hours_worked !== null ? round((float) $att->hours_worked, 2) : null,
                'status' => $att->status,
                'clock_in_method' => $att->clock_in_method,
            ])
            ->values()
            ->all();

        // Personal ticket & commission summary (handles "Served by" attribution)
        $ticketsSummary = [
            'today_count' => 0,
            'today_revenue' => 0.0,
            'month_count' => 0,
            'month_revenue' => 0.0,
            'commission_rate' => 2.0,
            'month_commission' => 0.0,
            'currency_symbol' => $currencySymbol,
        ];

        if ($tenantId) {
            $todaySalesQ = ServerAttribution::salesQueryForUser($tenantId, $user, $todayStart, $todayEnd);
            $monthSalesQ = ServerAttribution::salesQueryForUser($tenantId, $user, $monthStart, $monthEnd);

            $todayCount = (int) (clone $todaySalesQ)->count();
            $todayRevenue = round((float) (clone $todaySalesQ)->sum('total'), 2);
            $monthCount = (int) (clone $monthSalesQ)->count();
            $monthRevenue = round((float) (clone $monthSalesQ)->sum('total'), 2);

            $profile = EmployeePayrollProfile::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('user_id', $user->id)
                ->first();
            $commRate = $profile
                ? (float) $profile->commission_rate_percent
                : 0.0;

            $minCommSales = $user->tenant
                ? $user->tenant->effectiveMinCommissionSales()
                : \App\Models\Tenant::DEFAULT_MIN_COMMISSION_SALES;
            $qualifies = $monthRevenue >= $minCommSales;

            $ticketsSummary = [
                'today_count' => $todayCount,
                'today_revenue' => $todayRevenue,
                'month_count' => $monthCount,
                'month_revenue' => $monthRevenue,
                'commission_rate' => $commRate,
                'min_commission_sales' => $minCommSales,
                'qualifies_for_commission' => $qualifies,
                'month_commission' => $qualifies ? round($monthRevenue * ($commRate / 100), 2) : 0.0,
                'currency_symbol' => $currencySymbol,
            ];
        }

        $ownerSummary = null;
        if ($tenantId && in_array($user->role, ['superadmin', 'admin'], true)) {
            $activeSalesBase = Sale::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereNull('deleted_at')
                ->where(function ($q) {
                    $q->whereNull('payment_status')
                        ->orWhere('payment_status', '!=', 'cancelled');
                });

            $dailySalesQ = (clone $activeSalesBase)->whereBetween('created_at', [$todayStart, $todayEnd]);
            $monthlySalesQ = (clone $activeSalesBase)->whereBetween('created_at', [$monthStart, $monthEnd]);

            $dailyExpCombined = FinancialAccounting::combinedOperatingExpenses($tenantId, $todayStart, $todayEnd);
            $monthlyExpCombined = FinancialAccounting::combinedOperatingExpenses($tenantId, $monthStart, $monthEnd);

            $recentExpenses = Expense::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->orderByDesc('expense_date')
                ->orderByDesc('id')
                ->limit(8)
                ->get()
                ->map(fn (Expense $exp) => [
                    'id' => $exp->id,
                    'category' => $exp->category,
                    'description' => $exp->description ?: ucfirst((string) $exp->category),
                    'amount' => round((float) $exp->amount, 2),
                    'expense_date' => $exp->expense_date,
                ])
                ->values()
                ->all();

            $todayStaffAttendance = Attendance::withoutGlobalScopes()
                ->with(['user', 'fingerprintTemplate', 'branch'])
                ->where('tenant_id', $tenantId)
                ->where('date', $today)
                ->orderByDesc('updated_at')
                ->get()
                ->map(fn (Attendance $att) => [
                    'staff_name' => $att->user?->name ?? $att->fingerprintTemplate?->person_name ?? ('Staff #' . $att->user_id),
                    'branch_name' => $att->branch?->name,
                    'check_in' => $att->check_in,
                    'check_out' => $att->check_out,
                    'hours_worked' => $att->hours_worked !== null ? round((float) $att->hours_worked, 2) : null,
                    'status' => $att->status,
                ])
                ->values()
                ->all();

            $recentLoginScans = AttendanceScanLog::with(['user', 'branch'])
                ->where('tenant_id', $tenantId)
                ->orderByDesc('created_at')
                ->limit(15)
                ->get()
                ->map(fn (AttendanceScanLog $log) => [
                    'staff_name' => $log->user?->name ?? 'Unknown',
                    'action' => $log->action,
                    'branch_name' => $log->branch?->name,
                    'within_geofence' => $log->within_geofence,
                    'distance_meters' => $log->distance_meters,
                    'scanned_at' => $log->created_at?->toDateTimeString(),
                ])
                ->values()
                ->all();

            $staffTicketsMonth = ServerAttribution::staffPerformanceSummary($tenantId, $monthStart, $monthEnd)
                ->take(10)
                ->map(fn ($row) => [
                    'staff_name' => $row->staff_name,
                    'staff_role' => $row->staff_role,
                    'tickets_count' => (int) $row->sales_count,
                    'total_revenue' => round((float) $row->total_revenue, 2),
                    'commission_earned' => round((float) $row->commission_earned, 2),
                ])
                ->values()
                ->all();

            $bs = FinancialAccounting::balanceSheet($tenantId);

            $ownerSummary = [
                'currency_symbol' => $currencySymbol,
                'daily_sales_total' => round((float) (clone $dailySalesQ)->sum('total'), 2),
                'daily_sales_count' => (int) (clone $dailySalesQ)->count(),
                'monthly_sales_total' => round((float) (clone $monthlySalesQ)->sum('total'), 2),
                'monthly_sales_count' => (int) (clone $monthlySalesQ)->count(),
                'daily_expenses_total' => $dailyExpCombined['total_operating_expenses'],
                'monthly_expenses_total' => $monthlyExpCombined['total_operating_expenses'],
                'recent_expenses' => $recentExpenses,
                'today_staff_attendance' => $todayStaffAttendance,
                'recent_login_scans' => $recentLoginScans,
                'staff_tickets_month' => $staffTicketsMonth,
                'balance_sheet' => $bs,
            ];
        }

        return [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'tenant_id' => $user->tenant_id,
                'tenant_name' => $user->tenant?->name,
                'branch_id' => $user->branch_id,
                'branch_name' => $user->branch?->name,
            ],
            'today_attendance' => $todayAttendance ? [
                'date' => $todayAttendance->date,
                'branch_name' => $todayAttendance->branch?->name,
                'premise_verified_at' => $todayAttendance->premise_verified_at?->toDateTimeString(),
                'check_in' => $todayAttendance->check_in,
                'check_out' => $todayAttendance->check_out,
                'hours_worked' => $todayAttendance->hours_worked,
                'status' => $todayAttendance->status,
            ] : null,
            'recent_scans' => $recentScans,
            'tickets_summary' => $ticketsSummary,
            'attendance_logs' => $attendanceLogs,
            'owner_summary' => $ownerSummary,
            'app_config' => $user->tenant ? $user->tenant->mobileAppConfig() : \App\Models\Tenant::DEFAULT_MOBILE_APP_CONFIG,
        ];
    }
}
