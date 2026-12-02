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
use Mockery;
use Tests\TestCase;

class StaffManagementPermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_manage_non_admin_staff_but_cannot_escalate_privileges(): void
    {
        $tenant = Tenant::create([
            'name' => 'Alpha Store',
            'business_type' => 'retail',
            'subscription_status' => 'active',
        ]);

        $branch = Branch::create([
            'tenant_id' => $tenant->id,
            'name' => 'Main Branch',
            'code' => 'MAIN',
            'is_active' => true,
        ]);

        $admin = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'admin',
        ]);

        $manager = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'manager',
        ]);

        $this->actingAs($manager)->get(route('users.index'))->assertOk();

        // Manager creates a cashier
        $this->actingAs($manager)
            ->post(route('users.store'), [
                'name' => 'New Cashier',
                'email' => 'cashier1@example.com',
                'password' => 'secret123',
                'role' => 'cashier',
                'branch_id' => $branch->id,
            ])
            ->assertRedirect(route('users.index'));

        $cashier = User::where('email', 'cashier1@example.com')->first();
        $this->assertNotNull($cashier);
        $this->assertSame($tenant->id, $cashier->tenant_id);

        // Manager edits that cashier
        $this->actingAs($manager)
            ->post(route('users.update', $cashier), [
                'name' => 'Updated Cashier',
                'email' => 'cashier1@example.com',
                'role' => 'accountant',
                'branch_id' => $branch->id,
            ])
            ->assertRedirect(route('users.index'));

        $this->assertSame('accountant', $cashier->fresh()->role);

        // Manager cannot create admin or manager
        $this->actingAs($manager)
            ->post(route('users.store'), [
                'name' => 'Rogue Admin',
                'email' => 'rogue@example.com',
                'password' => 'secret123',
                'role' => 'admin',
            ])
            ->assertSessionHasErrors('role');

        $this->actingAs($manager)
            ->post(route('users.store'), [
                'name' => 'Peer Manager',
                'email' => 'peer@example.com',
                'password' => 'secret123',
                'role' => 'manager',
            ])
            ->assertSessionHasErrors('role');

        // Manager cannot edit or delete an admin
        $this->actingAs($manager)
            ->post(route('users.update', $admin), [
                'name' => 'Hacked Admin',
                'email' => $admin->email,
                'role' => 'cashier',
            ])
            ->assertStatus(403);

        $this->actingAs($manager)
            ->post(route('users.delete', $admin))
            ->assertStatus(403);

        // Manager can delete the cashier/accountant
        $this->actingAs($manager)
            ->post(route('users.delete', $cashier))
            ->assertRedirect(route('users.index'));

        $this->assertNull(User::find($cashier->id));
    }

    public function test_superadmin_can_view_and_create_staff_for_selected_tenant(): void
    {
        $tenantA = Tenant::create([
            'name' => 'Store A',
            'business_type' => 'retail',
            'subscription_status' => 'active',
        ]);

        $tenantB = Tenant::create([
            'name' => 'Store B',
            'business_type' => 'restaurant',
            'subscription_status' => 'active',
        ]);

        $superadmin = User::factory()->create([
            'tenant_id' => null,
            'role' => 'superadmin',
        ]);

        $this->actingAs($superadmin)->get(route('users.index'))->assertOk();

        $this->actingAs($superadmin)
            ->post(route('users.store'), [
                'tenant_id' => $tenantB->id,
                'name' => 'Store B Cashier',
                'email' => 'storeb@example.com',
                'password' => 'secret123',
                'role' => 'cashier',
            ])
            ->assertRedirect(route('users.index', ['tenant_id' => $tenantB->id]));

        $created = User::withoutGlobalScopes()->where('email', 'storeb@example.com')->first();
        $this->assertNotNull($created);
        $this->assertSame($tenantB->id, $created->tenant_id);
        $this->assertSame('cashier', $created->role);
    }

    public function test_manager_can_enroll_fingerprint_and_export_csvs_but_cannot_revoke(): void
    {
        $tenant = Tenant::create([
            'name' => 'Biometric Store',
            'business_type' => 'retail',
            'subscription_status' => 'active',
        ]);

        $branch = Branch::create([
            'tenant_id' => $tenant->id,
            'name' => 'Main Branch',
            'code' => 'MAIN',
            'is_active' => true,
        ]);

        $manager = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'manager',
        ]);

        $cashier = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'cashier',
            'name' => 'Alice Staff',
        ]);

        $mockAfis = Mockery::mock(AfisService::class);
        $mockAfis->shouldReceive('extract')->once()->andReturn([
            'template' => [
                'template_base64' => base64_encode('tpl-bytes'),
                'hash_sha256' => 'hash-xyz',
            ],
        ]);
        $this->app->instance(AfisService::class, $mockAfis);

        $this->actingAs($manager)
            ->post(route('attendance.biometrics.enroll'), [
                'person_name' => 'Alice Staff',
                'user_id' => $cashier->id,
                'branch_id' => $branch->id,
                'fingerprint_image' => UploadedFile::fake()->image('finger.png'),
            ])
            ->assertRedirect();

        $template = FingerprintTemplate::first();
        $this->assertNotNull($template);

        // Manager cannot revoke
        $this->actingAs($manager)
            ->post(route('attendance.biometrics.revoke', $template))
            ->assertStatus(403);

        Attendance::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'user_id' => $cashier->id,
            'date' => now()->toDateString(),
            'check_in' => '08:00:00',
            'check_out' => '17:00:00',
            'status' => 'present',
            'clock_in_method' => 'qr',
            'clock_out_method' => 'qr',
            'hours_worked' => 9.00,
        ]);

        AttendanceScanLog::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'user_id' => $cashier->id,
            'action' => 'clock_in',
            'latitude' => 0.3476,
            'longitude' => 32.5825,
            'distance_meters' => 12,
            'within_geofence' => true,
        ]);

        $attCsv = $this->actingAs($manager)->get(route('attendance.biometrics.export_attendance'));
        $attCsv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $attCsv->headers->get('content-type'));

        $scanCsv = $this->actingAs($manager)->get(route('attendance.biometrics.export_scans'));
        $scanCsv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $scanCsv->headers->get('content-type'));
    }
}
