<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\AttendanceScanLog;
use App\Models\Branch;
use App\Models\FingerprintTemplate;
use App\Models\PublicHoliday;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AfisService;
use App\Support\AttendancePdfBuilder;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class BiometricAttendanceController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();
        if (!in_array($user->role, ['superadmin', 'admin', 'manager', 'accountant'], true)) {
            abort(403, 'Unauthorized access to biometric attendance administration.');
        }

        $isSuperadmin = $user->role === 'superadmin';
        $canAdminBiometrics = in_array($user->role, ['superadmin', 'admin'], true);
        $tenantId = $isSuperadmin ? $request->input('tenant_id') : $user->tenant_id;

        Attendance::autoCloseOpenShifts($tenantId ? (int) $tenantId : null);

        $templatesQuery = FingerprintTemplate::with(['user', 'branch', 'tenant', 'enrolledBy', 'revokedBy'])
            ->orderByDesc('created_at');
        if ($tenantId) {
            $templatesQuery->where('tenant_id', $tenantId);
        }
        $templates = $templatesQuery->get();

        $branchesQuery = Branch::where('is_active', true)->orderBy('name');
        if ($tenantId) {
            $branchesQuery->where('tenant_id', $tenantId);
        }
        $branches = $branchesQuery->get();
        foreach ($branches as $branch) {
            $branch->ensureQrToken();
        }

        $staffQuery = User::withoutGlobalScopes()->where('role', '!=', 'superadmin')->orderBy('name');
        if ($tenantId) {
            $staffQuery->where('tenant_id', $tenantId);
        }
        $staffUsers = $staffQuery->get(['id', 'name', 'email', 'role', 'tenant_id', 'branch_id']);

        $attendancesQuery = Attendance::withoutGlobalScopes()
            ->with(['user', 'branch', 'fingerprintTemplate'])
            ->orderByDesc('date')
            ->orderByDesc('updated_at')
            ->limit(50);
        if ($tenantId) {
            $attendancesQuery->where('tenant_id', $tenantId);
        }
        $attendances = $attendancesQuery->get();

        $scanLogsQuery = AttendanceScanLog::with(['user', 'branch'])
            ->orderByDesc('created_at')
            ->limit(40);
        if ($tenantId) {
            $scanLogsQuery->where('tenant_id', $tenantId);
        }
        $scanLogs = $scanLogsQuery->get();

        $tenants = $isSuperadmin ? Tenant::orderBy('name')->get(['id', 'name']) : collect();
        $googleMapsApiKey = config('services.google_maps.api_key');

        $publicHolidaysQuery = PublicHoliday::withoutGlobalScopes()->orderByDesc('holiday_date');
        if ($tenantId) {
            $publicHolidaysQuery->where('tenant_id', $tenantId);
        }
        $publicHolidays = $publicHolidaysQuery->get();

        return view('attendance.biometrics', compact(
            'templates',
            'branches',
            'staffUsers',
            'attendances',
            'scanLogs',
            'tenants',
            'tenantId',
            'isSuperadmin',
            'canAdminBiometrics',
            'googleMapsApiKey',
            'publicHolidays'
        ));
    }

    public function enrollFingerprint(Request $request, AfisService $afis)
    {
        $authUser = auth()->user();
        if (!in_array($authUser->role, ['superadmin', 'admin', 'manager'], true)) {
            abort(403, 'Only superadmins, admins, or managers can enroll fingerprints.');
        }

        $data = $request->validate([
            'person_name' => 'required|string|max:150',
            'user_id' => 'nullable|exists:users,id',
            'branch_id' => 'nullable|exists:branches,id',
            'tenant_id' => 'nullable|exists:tenants,id',
            'dpi' => 'nullable|integer|min:100|max:1200',
            'fingerprint_image' => 'nullable|file|mimes:png,bmp,jpg,jpeg,webp|max:4096',
            'image_base64' => 'nullable|string',
            'allow_system_login' => 'nullable|boolean',
        ]);

        $linkedUser = !empty($data['user_id']) ? User::withoutGlobalScopes()->find($data['user_id']) : null;
        $targetBranch = !empty($data['branch_id']) ? Branch::withoutGlobalScopes()->find($data['branch_id']) : null;

        if ($authUser->role !== 'superadmin') {
            if (!empty($data['tenant_id']) && (int) $data['tenant_id'] !== (int) $authUser->tenant_id) {
                abort(403, 'You cannot enroll fingerprints outside your tenant.');
            }
            if (!empty($data['user_id']) && (!$linkedUser || (int) $linkedUser->tenant_id !== (int) $authUser->tenant_id)) {
                abort(403, 'You cannot enroll fingerprints for users outside your tenant.');
            }
            if (!empty($data['branch_id']) && (!$targetBranch || (int) $targetBranch->tenant_id !== (int) $authUser->tenant_id)) {
                abort(403, 'You cannot assign biometric templates to a branch outside your tenant.');
            }
        }

        $imageBase64 = $data['image_base64'] ?? null;
        if (!$imageBase64 && $request->hasFile('fingerprint_image')) {
            $imageBase64 = base64_encode(file_get_contents($request->file('fingerprint_image')->getRealPath()));
        }

        if (!$imageBase64) {
            return back()->withErrors(['fingerprint_image' => 'Please provide a fingerprint scan image or base64 payload.']);
        }

        try {
            $extracted = $afis->extract($imageBase64, (int) ($data['dpi'] ?? 512));
        } catch (Throwable $e) {
            return back()->withErrors(['fingerprint_image' => 'Biometric extraction failed: ' . $e->getMessage()]);
        }

        $templateBase64 = data_get($extracted, 'template.template_base64');
        if (!$templateBase64) {
            return back()->withErrors(['fingerprint_image' => 'AFIS did not return a valid template.']);
        }

        $tenantId = $authUser->role === 'superadmin'
            ? ($data['tenant_id'] ?? $linkedUser?->tenant_id ?? $targetBranch?->tenant_id)
            : $authUser->tenant_id;

        $imagePath = $this->storePrivateFingerprintImage($imageBase64);
        $allowLogin = $linkedUser
            ? ($request->has('allow_system_login') ? $request->boolean('allow_system_login') : true)
            : false;

        FingerprintTemplate::create([
            'tenant_id' => $tenantId,
            'branch_id' => $targetBranch?->id ?? $linkedUser?->branch_id,
            'user_id' => $linkedUser?->id,
            'person_name' => $data['person_name'],
            'template_base64' => $templateBase64,
            'hash_sha256' => data_get($extracted, 'template.hash_sha256'),
            'image_path' => $imagePath,
            'is_revoked' => false,
            'allow_system_login' => $allowLogin,
            'enrolled_by' => $authUser->id,
        ]);

        return back()->with('success', "Fingerprint enrolled for {$data['person_name']}.");
    }

    public function toggleLoginAccess(FingerprintTemplate $template)
    {
        $authUser = auth()->user();
        if (!in_array($authUser->role, ['superadmin', 'admin'], true)) {
            abort(403);
        }
        if ($authUser->role !== 'superadmin' && $template->tenant_id !== $authUser->tenant_id) {
            abort(403);
        }

        $willAllowLogin = !$template->allow_system_login;
        if ($willAllowLogin && !$template->user_id) {
            return back()->withErrors(['error' => 'Link a staff user account before enabling system login for this fingerprint.']);
        }

        $template->update(['allow_system_login' => $willAllowLogin]);
        $label = $willAllowLogin ? 'System Login + Check-In' : 'Office Check-In Only (No System Login)';

        return back()->with('success', "Updated biometric access for {$template->person_name} to: {$label}.");
    }

    public function showFingerprintImage(FingerprintTemplate $template)
    {
        if (auth()->user()->role !== 'superadmin') {
            abort(403, 'Only superadmins can view stored fingerprint images.');
        }

        if (!$template->image_path || !Storage::disk('local')->exists($template->image_path)) {
            abort(404);
        }

        $bytes = Storage::disk('local')->get($template->image_path);
        $ext = strtolower(pathinfo($template->image_path, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'bmp' => 'image/bmp',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            default => 'image/png',
        };

        return response($bytes, 200, [
            'Content-Type' => $mime,
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function storePrivateFingerprintImage(string $imageBase64): ?string
    {
        $clean = str_contains($imageBase64, ',')
            ? explode(',', $imageBase64, 2)[1]
            : $imageBase64;
        $clean = preg_replace('/\s+/', '', trim($clean));
        $clean = strtr($clean, '-_', '+/');
        $rem = strlen($clean) % 4;
        if ($rem > 0) {
            $clean .= str_repeat('=', 4 - $rem);
        }

        $rawBytes = base64_decode($clean, true);
        if ($rawBytes === false || $rawBytes === '') {
            return null;
        }

        $ext = 'png';
        if (str_starts_with($rawBytes, "\x89PNG")) {
            $ext = 'png';
        } elseif (str_starts_with($rawBytes, 'BM')) {
            $ext = 'bmp';
        } elseif (str_starts_with($rawBytes, "\xFF\xD8\xFF")) {
            $ext = 'jpg';
        } elseif (strlen($rawBytes) >= 12 && substr($rawBytes, 0, 4) === 'RIFF' && substr($rawBytes, 8, 4) === 'WEBP') {
            $ext = 'webp';
        }

        $path = 'fingerprints/' . Str::uuid()->toString() . '.' . $ext;
        Storage::disk('local')->put($path, $rawBytes);

        return $path;
    }

    public function toggleRevoke(FingerprintTemplate $template)
    {
        $authUser = auth()->user();
        if (!in_array($authUser->role, ['superadmin', 'admin'], true)) {
            abort(403);
        }
        if ($authUser->role !== 'superadmin' && $template->tenant_id !== $authUser->tenant_id) {
            abort(403);
        }

        $willRevoke = !$template->is_revoked;
        $template->update([
            'is_revoked' => $willRevoke,
            'revoked_at' => $willRevoke ? now() : null,
            'revoked_by' => $willRevoke ? $authUser->id : null,
        ]);

        $statusLabel = $willRevoke ? 'revoked' : 'restored';
        return back()->with('success', "Fingerprint access for {$template->person_name} has been {$statusLabel}.");
    }

    public function fingerprintClockIn(Request $request, AfisService $afis)
    {
        $authUser = auth()->user();
        $data = $request->validate([
            'fingerprint_image' => 'nullable|file|mimes:png,bmp,jpg,jpeg,webp|max:4096',
            'image_base64' => 'nullable|string',
            'branch_id' => 'nullable|exists:branches,id',
            'dpi' => 'nullable|integer|min:100|max:1200',
        ]);

        $imageBase64 = $data['image_base64'] ?? null;
        if (!$imageBase64 && $request->hasFile('fingerprint_image')) {
            $imageBase64 = base64_encode(file_get_contents($request->file('fingerprint_image')->getRealPath()));
        }

        if (!$imageBase64) {
            return response()->json(['message' => 'Fingerprint scan is required.'], 422);
        }

        $candidatesQuery = FingerprintTemplate::where('is_revoked', false);
        if ($authUser && $authUser->role !== 'superadmin' && $authUser->tenant_id) {
            $candidatesQuery->where('tenant_id', $authUser->tenant_id);
        }
        $templates = $candidatesQuery->get();

        if ($templates->isEmpty()) {
            return response()->json(['message' => 'No active fingerprint templates enrolled.'], 404);
        }

        try {
            $extracted = $afis->extract($imageBase64, (int) ($data['dpi'] ?? 512));
            $probeBase64 = data_get($extracted, 'template.template_base64');
            $identifyResult = $afis->identify($probeBase64, $templates->map(fn ($t) => [
                'id' => (string) $t->id,
                'template_base64' => $t->template_base64,
            ])->all());
        } catch (Throwable $e) {
            return response()->json(['message' => 'AFIS error: ' . $e->getMessage()], 503);
        }

        $bestMatch = data_get($identifyResult, 'best_match', []);
        if (($bestMatch['decision'] ?? 'NO_MATCH') !== 'MATCH') {
            return response()->json([
                'decision' => 'NO_MATCH',
                'score' => $bestMatch['score'] ?? 0,
                'message' => 'Fingerprint did not match any active staff record.',
            ], 401);
        }

        $matched = $templates->firstWhere('id', (int) $bestMatch['id']);
        $today = Carbon::today()->toDateString();
        $nowTime = Carbon::now()->toTimeString();
        $now = Carbon::now();

        $attendance = Attendance::where('date', $today)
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
                'branch_id' => $data['branch_id'] ?? $matched->branch_id,
                'user_id' => $matched->user_id,
                'fingerprint_template_id' => $matched->id,
                'date' => $today,
                'check_in' => $nowTime,
                'status' => Attendance::resolveCheckInStatus($now),
                'clock_in_method' => 'fingerprint',
                'shift_started_at' => $now,
            ]);
        } else {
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

        session([
            'biometric_shift_verified_person' => $matched->person_name,
            'biometric_shift_verified_user_id' => $matched->user_id,
            'biometric_shift_started_at' => $now->toIso8601String(),
        ]);

        return response()->json([
            'decision' => 'MATCH',
            'score' => $bestMatch['score'] ?? null,
            'person_name' => $matched->person_name,
            'user_id' => $matched->user_id,
            'clocked_in_at' => $attendance->check_in,
            'shift_started_at' => optional($attendance->shift_started_at)->toDateTimeString(),
            'message' => "Welcome {$matched->person_name}! Clocked in and shift started.",
        ]);
    }

    public function updateBranchGeofence(Request $request, Branch $branch)
    {
        $authUser = auth()->user();
        if (!in_array($authUser->role, ['superadmin', 'admin'], true)) {
            abort(403);
        }
        if ($authUser->role !== 'superadmin' && $branch->tenant_id !== $authUser->tenant_id) {
            abort(403);
        }

        $data = $request->validate([
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'geofence_radius_meters' => 'required|integer|min:10|max:5000',
            'regenerate_qr' => 'nullable|boolean',
        ]);

        $updates = [
            'latitude' => $data['latitude'],
            'longitude' => $data['longitude'],
            'geofence_radius_meters' => $data['geofence_radius_meters'],
        ];

        if ($request->boolean('regenerate_qr') || !$branch->qr_token) {
            $updates['qr_token'] = 'BR-' . strtoupper(Str::random(24));
        }

        $branch->update($updates);

        return back()->with('success', "Shop location & geofence updated for {$branch->name}.");
    }

    public function qrScan(Request $request)
    {
        $data = $request->validate([
            'qr_token' => 'required|string|max:500',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
        ]);

        $token = Branch::extractQrTokenFromPayload($data['qr_token']);
        $branch = Branch::where('qr_token', $token)->where('is_active', true)->first();
        if (!$branch) {
            return response()->json(['message' => 'Invalid or inactive store QR code.'], 404);
        }

        if ($branch->latitude === null || $branch->longitude === null) {
            return response()->json(['message' => 'Shop GPS location has not been pinned yet by an admin.'], 422);
        }

        $userId = auth()->id();
        $lat = (float) $data['latitude'];
        $lng = (float) $data['longitude'];
        $distance = $branch->distanceMetersFrom($lat, $lng);
        $allowedRadius = (int) ($branch->geofence_radius_meters ?: 100);
        $withinGeofence = $distance !== null && $distance <= $allowedRadius;

        if (!$withinGeofence) {
            AttendanceScanLog::create([
                'tenant_id' => $branch->tenant_id,
                'branch_id' => $branch->id,
                'user_id' => $userId,
                'action' => 'rejected_outside_geofence',
                'latitude' => $lat,
                'longitude' => $lng,
                'distance_meters' => $distance,
                'within_geofence' => false,
                'ip_address' => $request->ip(),
                'notes' => "Scanned {$distance}m away (max {$allowedRadius}m).",
            ]);

            return response()->json([
                'status' => 'rejected_outside_geofence',
                'within_geofence' => false,
                'distance_meters' => $distance,
                'allowed_radius_meters' => $allowedRadius,
                'scanned_coordinates' => ['latitude' => $lat, 'longitude' => $lng],
                'message' => "Scan rejected: you are {$distance}m away from {$branch->name} (allowed radius: {$allowedRadius}m). Your coordinates have been logged.",
            ], 403);
        }

        $today = Carbon::today()->toDateString();
        $now = Carbon::now();
        $nowTime = $now->toTimeString();

        $attendance = $userId
            ? Attendance::where('user_id', $userId)->where('date', $today)->first()
            : null;

        if (!$attendance) {
            $attendance = Attendance::create([
                'tenant_id' => $branch->tenant_id,
                'branch_id' => $branch->id,
                'premise_branch_id' => $branch->id,
                'user_id' => $userId,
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
                'user_id' => $userId,
                'action' => 'premise_verified',
                'latitude' => $lat,
                'longitude' => $lng,
                'distance_meters' => $distance,
                'within_geofence' => true,
                'ip_address' => $request->ip(),
                'notes' => 'QR premise verification inside branch — awaiting fingerprint scan.',
            ]);

            return response()->json([
                'status' => 'premise_verified',
                'within_geofence' => true,
                'requires_fingerprint' => true,
                'distance_meters' => $distance,
                'premise_verified_at' => $attendance->premise_verified_at?->toDateTimeString(),
                'message' => "On-premise arrival verified at {$branch->name} ({$distance}m from shop pin). Scan your fingerprint to register your attendance.",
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
                'user_id' => $userId,
                'action' => 'premise_verified',
                'latitude' => $lat,
                'longitude' => $lng,
                'distance_meters' => $distance,
                'within_geofence' => true,
                'ip_address' => $request->ip(),
                'notes' => 'QR premise re-verified — awaiting fingerprint scan.',
            ]);

            return response()->json([
                'status' => 'premise_verified',
                'within_geofence' => true,
                'requires_fingerprint' => true,
                'distance_meters' => $distance,
                'premise_verified_at' => $attendance->premise_verified_at?->toDateTimeString(),
                'message' => "On-premise arrival verified at {$branch->name} ({$distance}m from shop pin). Scan your fingerprint to register your attendance.",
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
                'user_id' => $userId,
                'action' => 'clock_out',
                'latitude' => $lat,
                'longitude' => $lng,
                'distance_meters' => $distance,
                'within_geofence' => true,
                'ip_address' => $request->ip(),
                'notes' => "QR Clock-Out ({$hoursWorked} hrs worked).",
            ]);

            return response()->json([
                'status' => 'clocked_out',
                'within_geofence' => true,
                'distance_meters' => $distance,
                'check_in' => $attendance->check_in,
                'check_out' => $attendance->check_out,
                'hours_worked' => $hoursWorked,
                'message' => "Clocked out at {$branch->name}. Hours in office: {$hoursWorked} hrs.",
            ]);
        }

        return response()->json([
            'status' => 'already_completed',
            'check_in' => $attendance->check_in,
            'check_out' => $attendance->check_out,
            'hours_worked' => $attendance->hours_worked,
            'message' => 'Already clocked in and clocked out for today.',
        ], 200);
    }

    public function exportAttendanceCsv(Request $request)
    {
        $authUser = auth()->user();
        if (!in_array($authUser->role, ['superadmin', 'admin', 'manager', 'accountant'], true)) {
            abort(403);
        }

        $tenantId = $authUser->role === 'superadmin' ? $request->input('tenant_id') : $authUser->tenant_id;

        $query = Attendance::withoutGlobalScopes()
            ->with(['user', 'branch', 'fingerprintTemplate'])
            ->orderByDesc('date')
            ->orderByDesc('updated_at');
        if ($tenantId) {
            $query->where('tenant_id', $tenantId);
        }
        $rows = $query->get();

        $filename = 'attendance-report-' . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, [
                'Date',
                'Person / Staff',
                'Branch',
                'Clock In',
                'Clock-In Method',
                'Shift Started (Fingerprint)',
                'Clock Out',
                'Clock-Out Method',
                'Hours in Office',
                'Status',
            ]);

            foreach ($rows as $att) {
                $person = $att->user?->name ?? $att->fingerprintTemplate?->person_name ?? ('Staff #' . $att->user_id);
                fputcsv($out, [
                    $this->sanitizeCsvCell($att->date),
                    $this->sanitizeCsvCell($person),
                    $this->sanitizeCsvCell($att->branch?->name ?? '-'),
                    $this->sanitizeCsvCell($att->check_in ?? '-'),
                    $this->sanitizeCsvCell($att->clock_in_method ? strtoupper($att->clock_in_method) : '-'),
                    $this->sanitizeCsvCell($att->shift_started_at ? $att->shift_started_at->format('Y-m-d H:i:s') : '-'),
                    $this->sanitizeCsvCell($att->check_out ?? '-'),
                    $this->sanitizeCsvCell($att->clock_out_method ? strtoupper($att->clock_out_method) : '-'),
                    $att->hours_worked !== null ? number_format($att->hours_worked, 2) : '-',
                    $this->sanitizeCsvCell(strtoupper((string) $att->status)),
                ]);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function exportAttendancePdf(Request $request)
    {
        $authUser = auth()->user();
        if (!in_array($authUser->role, ['superadmin', 'admin', 'manager', 'accountant'], true)) {
            abort(403);
        }

        $tenantId = $authUser->role === 'superadmin' ? $request->input('tenant_id') : $authUser->tenant_id;
        Attendance::autoCloseOpenShifts($tenantId ? (int) $tenantId : null);

        $query = Attendance::withoutGlobalScopes()
            ->with(['user', 'branch', 'fingerprintTemplate'])
            ->orderByDesc('date')
            ->orderByDesc('updated_at');

        if ($tenantId) {
            $query->where('tenant_id', $tenantId);
        }

        $periodLabel = 'All Recorded Dates';
        if ($request->filled('date_from') || $request->filled('date_to')) {
            $from = $request->filled('date_from') ? Carbon::parse($request->input('date_from'))->toDateString() : null;
            $to = $request->filled('date_to') ? Carbon::parse($request->input('date_to'))->toDateString() : null;
            if ($from && $to && $from > $to) {
                [$from, $to] = [$to, $from];
            }
            if ($from) {
                $query->where('date', '>=', $from);
            }
            if ($to) {
                $query->where('date', '<=', $to);
            }
            $periodLabel = ($from ?? 'Start') . ' to ' . ($to ?? 'Today');
        } elseif ($request->filled('day')) {
            $day = Carbon::parse($request->input('day'))->toDateString();
            $query->where('date', $day);
            $periodLabel = 'Date: ' . $day;
        } elseif ($request->filled('month')) {
            $parts = explode('-', (string) $request->input('month'));
            if (count($parts) === 2) {
                $monthStart = Carbon::create((int) $parts[0], (int) $parts[1], 1)->startOfMonth();
                $monthEnd = $monthStart->copy()->endOfMonth();
                $query->whereBetween('date', [$monthStart->toDateString(), $monthEnd->toDateString()]);
                $periodLabel = $monthStart->format('F Y');
            }
        } elseif ($request->filled('period') && $request->input('period') !== 'all') {
            $period = (string) $request->input('period');
            if ($period === 'daily') {
                $today = Carbon::today()->toDateString();
                $query->where('date', $today);
                $periodLabel = 'Daily (' . $today . ')';
            } elseif ($period === 'weekly') {
                $start = Carbon::now()->startOfWeek()->toDateString();
                $end = Carbon::now()->endOfWeek()->toDateString();
                $query->whereBetween('date', [$start, $end]);
                $periodLabel = "Weekly ({$start} to {$end})";
            } elseif ($period === 'monthly') {
                $start = Carbon::now()->startOfMonth()->toDateString();
                $end = Carbon::now()->endOfMonth()->toDateString();
                $query->whereBetween('date', [$start, $end]);
                $periodLabel = Carbon::now()->format('F Y');
            }
        }

        if ($request->filled('branch_id')) {
            $query->where('branch_id', (int) $request->input('branch_id'));
        }
        $staffFilterId = $request->input('user_id') ?: $request->input('seller_id');
        if (!empty($staffFilterId)) {
            $query->where('user_id', (int) $staffFilterId);
            $staffUser = User::withoutGlobalScopes()->find((int) $staffFilterId);
            if ($staffUser) {
                $periodLabel .= ' — Staff: ' . $staffUser->name;
            }
        }

        $rows = $query->get();
        $tenant = $tenantId ? Tenant::find($tenantId) : null;

        $holidaysByDate = $tenantId
            ? PublicHoliday::withoutGlobalScopes()->where('tenant_id', $tenantId)->get()->keyBy(fn ($h) => $h->holiday_date->toDateString())
            : collect();

        foreach ($rows as $att) {
            $ot = Attendance::calculateOvertimeBreakdown($att, $holidaysByDate);
            $att->computed_overtime_hours = $ot['overtime_hours'];
            $att->is_public_holiday = $ot['is_public_holiday'];
            $att->holiday_name = $ot['holiday_name'];
        }

        $pdfBytes = AttendancePdfBuilder::build($rows, [
            'business_name' => $tenant?->name ?? 'All Businesses (Superadmin)',
            'location' => $tenant?->location ?? '',
            'phone' => $tenant?->phone ?? '',
            'office_hours' => Attendance::officeHoursLabel(),
            'period_label' => $periodLabel,
            'generated_at' => Carbon::now()->format('D, d M Y h:i A') . ' EAT',
            'prepared_by' => $authUser->name,
        ]);

        $filename = 'attendance-sheet-' . now()->format('Y-m-d') . '.pdf';
        $disposition = $request->boolean('inline') ? 'inline' : 'attachment';

        return response($pdfBytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "{$disposition}; filename=\"{$filename}\"",
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    public function exportScanLogsCsv(Request $request)
    {
        $authUser = auth()->user();
        if (!in_array($authUser->role, ['superadmin', 'admin', 'manager', 'accountant'], true)) {
            abort(403);
        }

        $tenantId = $authUser->role === 'superadmin' ? $request->input('tenant_id') : $authUser->tenant_id;

        $query = AttendanceScanLog::with(['user', 'branch'])->orderByDesc('created_at');
        if ($tenantId) {
            $query->where('tenant_id', $tenantId);
        }
        $rows = $query->get();

        $filename = 'qr-geofence-scans-' . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, [
                'Timestamp',
                'Staff',
                'Branch',
                'Action',
                'Within Premise',
                'Distance (m)',
                'Latitude',
                'Longitude',
                'IP Address',
                'Notes',
            ]);

            foreach ($rows as $log) {
                fputcsv($out, [
                    $this->sanitizeCsvCell($log->created_at?->format('Y-m-d H:i:s') ?? '-'),
                    $this->sanitizeCsvCell($log->user?->name ?? 'Unknown'),
                    $this->sanitizeCsvCell($log->branch?->name ?? '-'),
                    $this->sanitizeCsvCell(strtoupper((string) $log->action)),
                    $log->within_geofence ? 'YES' : 'NO',
                    $log->distance_meters !== null ? $log->distance_meters : '-',
                    $log->latitude,
                    $log->longitude,
                    $this->sanitizeCsvCell($log->ip_address ?? '-'),
                    $this->sanitizeCsvCell($log->notes ?? ''),
                ]);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    private function sanitizeCsvCell(mixed $value): string
    {
        $str = (string) ($value ?? '');
        if ($str === '' || $str === '-' || is_numeric($str)) {
            return $str;
        }

        if (preg_match('/^[\s]*[=+\-@\t\r]/', $str)) {
            return "'" . $str;
        }

        return $str;
    }

    public function storePublicHoliday(Request $request)
    {
        $user = auth()->user();
        if (!in_array($user->role, ['superadmin', 'admin', 'manager'], true)) {
            abort(403);
        }

        $tenantId = $user->role === 'superadmin'
            ? (int) ($request->input('tenant_id') ?: $user->tenant_id)
            : (int) $user->tenant_id;

        if (!$tenantId) {
            return back()->withErrors(['error' => 'Select a business/tenant before declaring a public holiday.']);
        }

        $data = $request->validate([
            'name' => 'required|string|max:150',
            'holiday_date' => 'required|date',
            'overtime_multiplier' => 'required|numeric|min:1|max:5',
            'notes' => 'nullable|string|max:255',
        ]);

        PublicHoliday::withoutGlobalScopes()->updateOrCreate(
            ['tenant_id' => $tenantId, 'holiday_date' => Carbon::parse($data['holiday_date'])->toDateString()],
            [
                'name' => trim($data['name']),
                'overtime_multiplier' => round((float) $data['overtime_multiplier'], 2),
                'notes' => $data['notes'] ?? null,
            ]
        );

        return back()->with('success', "Public holiday \"{$data['name']}\" saved and linked to biometric overtime & payroll.");
    }

    public function destroyPublicHoliday(PublicHoliday $holiday)
    {
        $user = auth()->user();
        if (!in_array($user->role, ['superadmin', 'admin', 'manager'], true)) {
            abort(403);
        }
        if ($user->role !== 'superadmin' && (int) $holiday->tenant_id !== (int) $user->tenant_id) {
            abort(403);
        }

        $holiday->delete();

        return back()->with('success', 'Public holiday removed.');
    }
}
