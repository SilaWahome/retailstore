<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceScanLog;
use App\Models\Branch;
use App\Models\FingerprintTemplate;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AfisService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class BiometricAttendanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_enroll_and_revoke_fingerprint_and_staff_can_clock_in_with_shift_start(): void
    {
        $tenant = Tenant::create([
            'name' => 'Test Store',
            'business_type' => 'retail',
            'subscription_status' => 'active',
        ]);

        $admin = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'admin',
        ]);

        $staff = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'cashier',
            'name' => 'John Cashier',
        ]);

        $mockAfis = Mockery::mock(AfisService::class);
        $mockAfis->shouldReceive('extract')->twice()->andReturn([
            'template' => [
                'template_base64' => base64_encode('fake-template-bytes'),
                'hash_sha256' => 'fakehash123',
            ],
        ]);
        $mockAfis->shouldReceive('identify')->once()->andReturn([
            'best_match' => [
                'id' => '1',
                'score' => 62.5,
                'decision' => 'MATCH',
            ],
        ]);
        $this->app->instance(AfisService::class, $mockAfis);

        $this->actingAs($admin)
            ->post(route('attendance.biometrics.enroll'), [
                'person_name' => 'John Cashier',
                'user_id' => $staff->id,
                'fingerprint_image' => UploadedFile::fake()->image('finger.png'),
            ])
            ->assertRedirect();

        $template = FingerprintTemplate::first();
        $this->assertNotNull($template);
        $this->assertSame('John Cashier', $template->person_name);
        $this->assertFalse($template->is_revoked);

        $this->actingAs($staff)
            ->postJson(route('attendance.biometrics.clock_in'), [
                'fingerprint_image' => UploadedFile::fake()->image('probe.png'),
            ])
            ->assertOk()
            ->assertJsonPath('decision', 'MATCH')
            ->assertJsonPath('person_name', 'John Cashier');

        $attendance = Attendance::where('user_id', $staff->id)->first();
        $this->assertNotNull($attendance);
        $this->assertSame('fingerprint', $attendance->clock_in_method);
        $this->assertNotNull($attendance->shift_started_at);

        // Admin revokes fingerprint access
        $this->actingAs($admin)
            ->post(route('attendance.biometrics.revoke', $template))
            ->assertRedirect();

        $this->assertTrue($template->fresh()->is_revoked);
    }

    public function test_qr_scan_enforces_shop_geofence_and_logs_out_of_premise_coordinates(): void
    {
        $tenant = Tenant::create([
            'name' => 'Geo Store',
            'business_type' => 'retail',
            'subscription_status' => 'active',
        ]);

        $branch = Branch::create([
            'tenant_id' => $tenant->id,
            'name' => 'Main Branch',
            'code' => 'MAIN',
            'latitude' => 0.3475964,
            'longitude' => 32.5825197,
            'geofence_radius_meters' => 100,
            'qr_token' => 'BR-TESTTOKEN12345678901234',
            'is_active' => true,
        ]);

        $staff = User::factory()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'role' => 'cashier',
        ]);

        // 1. Scan from far away (outside geofence) -> 403 + coordinates logged
        $this->actingAs($staff)
            ->postJson(route('attendance.qr_scan'), [
                'qr_token' => $branch->qr_token,
                'latitude' => 0.4000000,
                'longitude' => 32.6200000,
            ])
            ->assertStatus(403)
            ->assertJsonPath('status', 'rejected_outside_geofence');

        $rejectedLog = AttendanceScanLog::where('action', 'rejected_outside_geofence')->first();
        $this->assertNotNull($rejectedLog);
        $this->assertEqualsWithDelta(0.4000000, $rejectedLog->latitude, 0.0001);
        $this->assertFalse($rejectedLog->within_geofence);

        // 2. Scan inside premise -> Verifies premise arrival (requires fingerprint next)
        $this->actingAs($staff)
            ->postJson(route('attendance.qr_scan'), [
                'qr_token' => $branch->qr_token,
                'latitude' => 0.3476000,
                'longitude' => 32.5825200,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'premise_verified')
            ->assertJsonPath('requires_fingerprint', true);

        // 3. Fingerprint scan registers check-in with qr+fingerprint method
        $tpl = FingerprintTemplate::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'user_id' => $staff->id,
            'person_name' => $staff->name,
            'template_base64' => base64_encode('geo-tpl'),
            'is_revoked' => false,
        ]);

        $mockAfis = Mockery::mock(AfisService::class);
        $mockAfis->shouldReceive('extract')->once()->andReturn([
            'template' => ['template_base64' => base64_encode('geo-probe'), 'hash_sha256' => 'gh'],
        ]);
        $mockAfis->shouldReceive('identify')->once()->andReturn([
            'best_match' => ['id' => (string) $tpl->id, 'score' => 68.0, 'decision' => 'MATCH'],
        ]);
        $this->app->instance(AfisService::class, $mockAfis);

        $this->actingAs($staff)
            ->postJson(route('attendance.biometrics.clock_in'), [
                'fingerprint_image' => UploadedFile::fake()->image('probe.png'),
            ])
            ->assertOk()
            ->assertJsonPath('decision', 'MATCH');

        // 4. Scan QR again on departure -> Clock Out + hours_worked recorded
        $this->actingAs($staff)
            ->postJson(route('attendance.qr_scan'), [
                'qr_token' => $branch->qr_token,
                'latitude' => 0.3476000,
                'longitude' => 32.5825200,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'clocked_out');

        $attendance = Attendance::where('user_id', $staff->id)->first();
        $this->assertNotNull($attendance->premise_verified_at);
        $this->assertSame('qr+fingerprint', $attendance->clock_in_method);
        $this->assertNotNull($attendance->check_in);
        $this->assertNotNull($attendance->check_out);
        $this->assertNotNull($attendance->hours_worked);
    }

    public function test_live_base64_enrollment_saves_private_fingerprint_image_for_superadmin_only(): void
    {
        Storage::fake('local');

        $tenant = Tenant::create([
            'name' => 'Live Scan Store',
            'business_type' => 'retail',
            'subscription_status' => 'active',
        ]);

        $superadmin = User::factory()->create([
            'tenant_id' => null,
            'role' => 'superadmin',
        ]);

        $admin = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'admin',
        ]);

        $manager = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'manager',
        ]);

        $mockAfis = Mockery::mock(AfisService::class);
        $mockAfis->shouldReceive('extract')->once()->andReturn([
            'template' => [
                'template_base64' => base64_encode('live-template-bytes'),
                'hash_sha256' => 'livehash789',
            ],
        ]);
        $this->app->instance(AfisService::class, $mockAfis);

        // Minimal valid 1x1 transparent PNG bytes as data URL
        $pngBase64 = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

        $this->actingAs($manager)
            ->post(route('attendance.biometrics.enroll'), [
                'person_name' => 'Live Capture Staff',
                'image_base64' => $pngBase64,
            ])
            ->assertRedirect();

        $template = FingerprintTemplate::where('person_name', 'Live Capture Staff')->first();
        $this->assertNotNull($template);
        $this->assertNotNull($template->image_path);
        $this->assertStringEndsWith('.png', $template->image_path);
        Storage::disk('local')->assertExists($template->image_path);

        $this->actingAs($superadmin)
            ->get(route('attendance.biometrics.image', $template))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        $this->actingAs($admin)
            ->get(route('attendance.biometrics.image', $template))
            ->assertStatus(403);

        $this->actingAs($manager)
            ->get(route('attendance.biometrics.image', $template))
            ->assertStatus(403);
    }

    public function test_digitalpersona_base64url_png_enrollment_saves_valid_png(): void
    {
        Storage::fake('local');

        $tenant = Tenant::create([
            'name' => 'DP Store',
            'business_type' => 'retail',
            'subscription_status' => 'active',
        ]);

        $admin = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'admin',
        ]);

        $mockAfis = Mockery::mock(AfisService::class);
        $mockAfis->shouldReceive('extract')->once()->andReturn([
            'template' => [
                'template_base64' => base64_encode('dp-template-bytes'),
                'hash_sha256' => 'dphash123',
            ],
        ]);
        $this->app->instance(AfisService::class, $mockAfis);

        // DigitalPersona SampleFormat.PngImage returns Base64Url (-/_ without = padding)
        $base64UrlPng = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk-A8AAQUBAScY42YAAAAASUVORK5CYII';

        $this->actingAs($admin)
            ->post(route('attendance.biometrics.enroll'), [
                'person_name' => 'DP Reader Staff',
                'image_base64' => $base64UrlPng,
            ])
            ->assertRedirect();

        $template = FingerprintTemplate::where('person_name', 'DP Reader Staff')->first();
        $this->assertNotNull($template);
        $this->assertNotNull($template->image_path);
        $this->assertStringEndsWith('.png', $template->image_path);
        Storage::disk('local')->assertExists($template->image_path);
        $this->assertStringStartsWith("\x89PNG", Storage::disk('local')->get($template->image_path));
    }

    public function test_staff_can_login_with_fingerprint_and_auto_starts_shift(): void
    {
        $tenant = Tenant::create([
            'name' => 'Biometric Login Shop',
            'business_type' => 'retail',
            'subscription_status' => 'active',
        ]);

        $branch = Branch::create([
            'tenant_id' => $tenant->id,
            'name' => 'HQ',
            'code' => 'HQ',
            'is_active' => true,
        ]);

        $staff = User::factory()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'role' => 'cashier',
            'name' => 'Samuel Teller',
        ]);

        $template = FingerprintTemplate::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'user_id' => $staff->id,
            'person_name' => 'Samuel Teller',
            'template_base64' => base64_encode('stored-tpl'),
            'is_revoked' => false,
        ]);

        $mockAfis = Mockery::mock(AfisService::class);
        $mockAfis->shouldReceive('extract')->once()->andReturn([
            'template' => [
                'template_base64' => base64_encode('probe-tpl'),
                'hash_sha256' => 'probehash',
            ],
        ]);
        $mockAfis->shouldReceive('identify')->once()->andReturn([
            'best_match' => [
                'id' => (string) $template->id,
                'score' => 75.2,
                'decision' => 'MATCH',
            ],
        ]);
        $this->app->instance(AfisService::class, $mockAfis);

        $base64UrlPng = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk-A8AAQUBAScY42YAAAAASUVORK5CYII';

        $this->postJson(route('login.fingerprint'), [
            'image_base64' => $base64UrlPng,
        ])
            ->assertOk()
            ->assertJsonPath('decision', 'MATCH')
            ->assertJsonPath('user_name', 'Samuel Teller');

        $this->assertAuthenticatedAs($staff);
        $this->assertSame($tenant->id, session('tenant_id'));

        $attendance = Attendance::withoutGlobalScopes()->where('user_id', $staff->id)->first();
        $this->assertNotNull($attendance);
        $this->assertSame('fingerprint', $attendance->clock_in_method);
        $this->assertNotNull($attendance->shift_started_at);
    }

    public function test_revoked_fingerprint_cannot_login(): void
    {
        $tenant = Tenant::create([
            'name' => 'Revoked Login Shop',
            'business_type' => 'retail',
            'subscription_status' => 'active',
        ]);

        $staff = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'cashier',
        ]);

        FingerprintTemplate::create([
            'tenant_id' => $tenant->id,
            'user_id' => $staff->id,
            'person_name' => $staff->name,
            'template_base64' => base64_encode('revoked-tpl'),
            'is_revoked' => true,
        ]);

        $base64UrlPng = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk-A8AAQUBAScY42YAAAAASUVORK5CYII';

        $this->postJson(route('login.fingerprint'), [
            'image_base64' => $base64UrlPng,
        ])->assertStatus(401);

        $this->assertGuest();
    }

    public function test_checkin_only_staff_can_check_in_and_out_without_login_and_admin_can_toggle_login_access(): void
    {
        $tenant = Tenant::create([
            'name' => 'Hospitality Kiosk',
            'business_type' => 'restaurant',
            'subscription_status' => 'active',
        ]);

        $admin = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'admin',
        ]);

        $manager = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'manager',
        ]);

        $waitress = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'cashier',
            'name' => 'Mary Waitress',
        ]);

        $template = FingerprintTemplate::create([
            'tenant_id' => $tenant->id,
            'user_id' => $waitress->id,
            'person_name' => 'Mary Waitress',
            'template_base64' => base64_encode('waitress-tpl'),
            'is_revoked' => false,
            'allow_system_login' => false,
        ]);

        $mockAfis = Mockery::mock(AfisService::class);
        $mockAfis->shouldReceive('extract')->times(3)->andReturn([
            'template' => [
                'template_base64' => base64_encode('probe-tpl'),
                'hash_sha256' => 'probehash',
            ],
        ]);
        $mockAfis->shouldReceive('identify')->times(3)->andReturn([
            'best_match' => [
                'id' => (string) $template->id,
                'score' => 68.4,
                'decision' => 'MATCH',
            ],
        ]);
        $this->app->instance(AfisService::class, $mockAfis);

        $base64UrlPng = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk-A8AAQUBAScY42YAAAAASUVORK5CYII';

        // 1. Waitress tries system login -> blocked (CHECKIN_ONLY), remains guest
        $this->postJson(route('login.fingerprint'), [
            'image_base64' => $base64UrlPng,
        ])
            ->assertStatus(403)
            ->assertJsonPath('decision', 'CHECKIN_ONLY');
        $this->assertGuest();

        // 2. Waitress scans on Office Check-In / Out (No Login) -> checked in, still guest
        $this->postJson(route('attendance.kiosk_checkin'), [
            'image_base64' => $base64UrlPng,
        ])
            ->assertOk()
            ->assertJsonPath('status', 'checked_in')
            ->assertJsonPath('person_name', 'Mary Waitress');
        $this->assertGuest();

        // 3. Second scan -> checked out with hours_worked calculated, still guest
        $this->postJson(route('attendance.kiosk_checkin'), [
            'image_base64' => $base64UrlPng,
        ])
            ->assertOk()
            ->assertJsonPath('status', 'checked_out')
            ->assertJsonPath('person_name', 'Mary Waitress');
        $this->assertGuest();

        $attendance = Attendance::withoutGlobalScopes()->where('user_id', $waitress->id)->first();
        $this->assertNotNull($attendance);
        $this->assertNotNull($attendance->check_in);
        $this->assertNotNull($attendance->check_out);
        $this->assertNotNull($attendance->hours_worked);

        // 4. Manager cannot change login access rights (Admin & Superadmin only)
        $this->actingAs($manager)
            ->post(route('attendance.biometrics.toggle_login_access', $template))
            ->assertStatus(403);

        // 5. Admin grants System Login right
        $this->actingAs($admin)
            ->post(route('attendance.biometrics.toggle_login_access', $template))
            ->assertRedirect();
        $this->assertTrue($template->fresh()->allow_system_login);
    }

    public function test_unlinked_waitress_can_check_in_without_user_account(): void
    {
        $tenant = Tenant::create([
            'name' => 'No Login Cafe',
            'business_type' => 'restaurant',
            'subscription_status' => 'active',
        ]);

        $template = FingerprintTemplate::create([
            'tenant_id' => $tenant->id,
            'user_id' => null,
            'person_name' => 'Grace Floor Waitress',
            'template_base64' => base64_encode('grace-tpl'),
            'is_revoked' => false,
            'allow_system_login' => false,
        ]);

        $mockAfis = Mockery::mock(AfisService::class);
        $mockAfis->shouldReceive('extract')->once()->andReturn([
            'template' => [
                'template_base64' => base64_encode('probe-tpl'),
                'hash_sha256' => 'probehash',
            ],
        ]);
        $mockAfis->shouldReceive('identify')->once()->andReturn([
            'best_match' => [
                'id' => (string) $template->id,
                'score' => 70.0,
                'decision' => 'MATCH',
            ],
        ]);
        $this->app->instance(AfisService::class, $mockAfis);

        $base64UrlPng = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk-A8AAQUBAScY42YAAAAASUVORK5CYII';

        $this->postJson(route('attendance.kiosk_checkin'), [
            'image_base64' => $base64UrlPng,
        ])
            ->assertOk()
            ->assertJsonPath('status', 'checked_in')
            ->assertJsonPath('person_name', 'Grace Floor Waitress');

        $this->assertGuest();

        $attendance = Attendance::withoutGlobalScopes()
            ->where('fingerprint_template_id', $template->id)
            ->first();
        $this->assertNotNull($attendance);
        $this->assertNull($attendance->user_id);
        $this->assertSame('fingerprint', $attendance->clock_in_method);
    }

    public function test_zkteco_sdk_is_loaded_on_login_and_biometrics_pages(): void
    {
        $this->assertFileExists(public_path('vendor/zkteco/zkteco.sdk.js'));
        $this->assertFileExists(public_path('downloads/LuxeShop-ZKTeco-Bridge-Windows.zip'));

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('vendor/zkteco/zkteco.sdk.js', false)
            ->assertSee('zkteco_sdk', false);

        $tenant = Tenant::create([
            'name' => 'ZK Store',
            'business_type' => 'retail',
            'subscription_status' => 'active',
        ]);
        $admin = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'admin',
        ]);

        $branch = Branch::create([
            'tenant_id' => $tenant->id,
            'name' => 'ZK Main Branch',
            'code' => 'ZK-01',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->get(route('attendance.biometrics.index'))
            ->assertOk()
            ->assertSee('vendor/zkteco/zkteco.sdk.js', false)
            ->assertSee('LuxeShop-ZKTeco-Bridge-Windows.zip', false)
            ->assertSee('zkteco_sdk', false)
            ->assertSee('btn-download-branch-qr', false)
            ->assertSee('Download QR (PNG)', false);
    }

    public function test_eat_timezone_and_official_office_hours_7am_to_9pm(): void
    {
        $this->assertSame('Africa/Kampala', config('app.timezone'));
        $this->assertSame('07:00', Attendance::officeOpenTime());
        $this->assertSame('21:00', Attendance::officeCloseTime());

        $tz = config('app.timezone');
        $this->assertSame('present', Attendance::resolveCheckInStatus(\Carbon\Carbon::parse('2026-12-08 06:58:00', $tz)));
        $this->assertSame('present', Attendance::resolveCheckInStatus(\Carbon\Carbon::parse('2026-12-08 07:00:00', $tz)));
        $this->assertSame('late', Attendance::resolveCheckInStatus(\Carbon\Carbon::parse('2026-12-08 07:01:00', $tz)));

        $tenant = Tenant::create([
            'name' => 'EAT Store',
            'business_type' => 'retail',
            'subscription_status' => 'active',
        ]);
        $branch = Branch::create([
            'tenant_id' => $tenant->id,
            'name' => 'Kampala Branch',
            'code' => 'KLA-01',
            'is_active' => true,
        ]);
        $staffA = User::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'role' => 'cashier']);
        $staffB = User::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'role' => 'cashier']);

        $dayShift = Attendance::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'user_id' => $staffA->id,
            'date' => '2026-12-08',
            'check_in' => '07:00:00',
            'status' => 'present',
            'clock_in_method' => 'fingerprint',
        ]);

        $lateNightShift = Attendance::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'user_id' => $staffB->id,
            'date' => '2026-12-08',
            'check_in' => '21:15:00',
            'status' => 'late',
            'clock_in_method' => 'fingerprint',
        ]);

        $closed = Attendance::autoCloseOpenShifts(
            $tenant->id,
            \Carbon\Carbon::parse('2026-12-08 21:30:00', $tz)
        );
        $this->assertSame(1, $closed);

        $dayShift->refresh();
        $this->assertSame('21:00:00', $dayShift->check_out);
        $this->assertSame('auto_close', $dayShift->clock_out_method);
        $this->assertSame(14.0, (float) $dayShift->hours_worked);

        $lateNightShift->refresh();
        $this->assertNull($lateNightShift->check_out);
    }

    public function test_dedicated_rotating_fingerprint_kiosk_works_for_guests_and_logged_in_managers_with_cooldown(): void
    {
        $tenant = Tenant::create([
            'name' => 'Rotating Kiosk Cafe',
            'business_type' => 'restaurant',
            'subscription_status' => 'active',
        ]);
        $branch = Branch::create([
            'tenant_id' => $tenant->id,
            'name' => 'Central Desk',
            'code' => 'CD-01',
            'is_active' => true,
        ]);
        $manager = User::factory()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'role' => 'manager',
        ]);
        $waitress = User::factory()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'role' => 'cashier',
            'name' => 'Sarah Server',
        ]);

        $template = FingerprintTemplate::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'user_id' => $waitress->id,
            'person_name' => 'Sarah Server',
            'template_base64' => base64_encode('sarah-tpl'),
            'is_revoked' => false,
            'allow_system_login' => false,
        ]);

        // Guest terminal can load /attendance/kiosk
        $this->get(route('attendance.kiosk'))
            ->assertOk()
            ->assertSee('vendor/zkteco/zkteco.sdk.js', false)
            ->assertSee('kiosk_cooldown_seconds', false);

        // Logged-in manager can also open /attendance/kiosk
        $this->actingAs($manager)
            ->get(route('attendance.kiosk'))
            ->assertOk()
            ->assertSee('Rotating Kiosk Cafe', false)
            ->assertSee('kiosk_cooldown_seconds', false);

        $mockAfis = Mockery::mock(AfisService::class);
        $mockAfis->shouldReceive('extract')->twice()->andReturn([
            'template' => ['template_base64' => base64_encode('probe-tpl'), 'hash_sha256' => 'kh1'],
        ]);
        $mockAfis->shouldReceive('identify')->twice()->andReturn([
            'best_match' => ['id' => (string) $template->id, 'score' => 79.5, 'decision' => 'MATCH'],
        ]);
        $this->app->instance(AfisService::class, $mockAfis);

        $base64UrlPng = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk-A8AAQUBAScY42YAAAAASUVORK5CYII';

        // Authenticated manager submits scan for Sarah without getting redirected (no guest-only 302)
        $this->actingAs($manager)
            ->postJson(route('attendance.kiosk_checkin'), [
                'image_base64' => $base64UrlPng,
                'kiosk_cooldown_seconds' => 60,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'checked_in')
            ->assertJsonPath('person_name', 'Sarah Server');

        $this->assertAuthenticatedAs($manager);

        // Immediate duplicate tap inside 60s returns cooldown instead of clocking out
        $this->actingAs($manager)
            ->postJson(route('attendance.kiosk_checkin'), [
                'image_base64' => $base64UrlPng,
                'kiosk_cooldown_seconds' => 60,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'cooldown')
            ->assertJsonPath('person_name', 'Sarah Server');

        $attendance = Attendance::withoutGlobalScopes()->where('user_id', $waitress->id)->first();
        $this->assertNotNull($attendance);
        $this->assertNotNull($attendance->check_in);
        $this->assertNull($attendance->check_out);
    }
}
