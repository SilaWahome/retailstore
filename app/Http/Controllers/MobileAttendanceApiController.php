<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\AttendanceScanLog;
use App\Models\Branch;
use App\Models\User;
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
        $today = Carbon::today()->toDateString();

        $todayAttendance = Attendance::withoutGlobalScopes()
            ->with('branch')
            ->where('user_id', $user->id)
            ->where('date', $today)
            ->first();

        $recentScans = AttendanceScanLog::with('branch')
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->limit(10)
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
        ];
    }
}
