<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceScanLog;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MobileQrAttendanceApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_login_qr_geofence_checkin_checkout_and_logout(): void
    {
        $tenant = Tenant::create([
            'name' => 'Luxe Cafe Ltd',
            'business_type' => 'restaurant',
            'subscription_status' => 'active',
        ]);

        $branch = Branch::create([
            'tenant_id' => $tenant->id,
            'name' => 'Downtown Branch',
            'code' => 'DT-01',
            'latitude' => 0.3475964,
            'longitude' => 32.5825197,
            'geofence_radius_meters' => 150,
            'qr_token' => 'BR-TESTQRTOKEN123456789012',
            'is_active' => true,
        ]);

        $otherTenant = Tenant::create([
            'name' => 'Other Store Ltd',
            'business_type' => 'retail',
            'subscription_status' => 'active',
        ]);

        $otherBranch = Branch::create([
            'tenant_id' => $otherTenant->id,
            'name' => 'Foreign Shop',
            'code' => 'FR-01',
            'latitude' => 0.3475964,
            'longitude' => 32.5825197,
            'geofence_radius_meters' => 150,
            'qr_token' => 'BR-FOREIGNTOKEN9876543210',
            'is_active' => true,
        ]);

        $staff = User::factory()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'role' => 'cashier',
            'email' => 'waiter@luxecafe.test',
            'password' => Hash::make('secret123'),
        ]);

        // Unauthenticated requests fail
        $this->getJson('/api/mobile/me')->assertStatus(401);

        // Wrong password returns 401
        $this->postJson('/api/mobile/login', [
            'email' => 'waiter@luxecafe.test',
            'password' => 'wrong-pass',
        ])->assertStatus(401);

        // Valid login returns Bearer token and profile
        $loginRes = $this->postJson('/api/mobile/login', [
            'email' => 'waiter@luxecafe.test',
            'password' => 'secret123',
        ])->assertOk()
            ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email', 'role', 'tenant_id', 'branch_name'], 'today_attendance', 'recent_scans']);

        $token = $loginRes->json('token');

        // /me works with Bearer token
        $this->withToken($token)
            ->getJson('/api/mobile/me')
            ->assertOk()
            ->assertJsonPath('user.email', 'waiter@luxecafe.test');

        // Scanning another tenant's QR is rejected
        $this->withToken($token)
            ->postJson('/api/mobile/attendance/qr-scan', [
                'qr_token' => $otherBranch->qr_token,
                'latitude' => 0.3475964,
                'longitude' => 32.5825197,
            ])
            ->assertStatus(403);

        // Scanning outside geofence (~5km away) is rejected and logged
        $this->withToken($token)
            ->postJson('/api/mobile/attendance/qr-scan', [
                'qr_token' => json_encode(['type' => 'retailstore_attendance', 'qr_token' => $branch->qr_token]),
                'latitude' => 0.3950,
                'longitude' => 32.6100,
            ])
            ->assertStatus(403)
            ->assertJsonPath('status', 'rejected_outside_geofence')
            ->assertJsonPath('within_geofence', false);

        $this->assertSame(
            1,
            AttendanceScanLog::where('user_id', $staff->id)
                ->where('action', 'rejected_outside_geofence')
                ->where('within_geofence', false)
                ->count()
        );

        // Scanning inside geofence clocks IN using JSON QR payload from biometrics page
        $this->withToken($token)
            ->postJson('/api/mobile/attendance/qr-scan', [
                'qr_token' => json_encode(['type' => 'retailstore_attendance', 'qr_token' => $branch->qr_token]),
                'latitude' => 0.3476000,
                'longitude' => 32.5825200,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'clocked_in')
            ->assertJsonPath('within_geofence', true);

        $attendance = Attendance::withoutGlobalScopes()->where('user_id', $staff->id)->first();
        $this->assertNotNull($attendance);
        $this->assertNotNull($attendance->check_in);
        $this->assertNull($attendance->check_out);
        $this->assertSame('qr', $attendance->clock_in_method);

        // Second scan inside geofence clocks OUT
        $this->withToken($token)
            ->postJson('/api/mobile/attendance/qr-scan', [
                'qr_token' => $branch->qr_token,
                'latitude' => 0.3476000,
                'longitude' => 32.5825200,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'clocked_out');

        $attendance->refresh();
        $this->assertNotNull($attendance->check_out);
        $this->assertSame('qr', $attendance->clock_out_method);

        // Logout revokes token
        $this->withToken($token)
            ->postJson('/api/mobile/logout')
            ->assertOk();

        $this->withToken($token)
            ->getJson('/api/mobile/me')
            ->assertStatus(401);
    }
}
