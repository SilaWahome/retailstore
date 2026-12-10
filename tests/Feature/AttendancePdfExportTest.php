<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendancePdfExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_roles_can_export_valid_attendance_pdf_and_cashier_is_forbidden(): void
    {
        $tenant = Tenant::create([
            'name' => 'Apex Pharmacy Uganda',
            'location' => 'Kampala Road',
            'phone' => '+256700111222',
            'business_type' => 'retail',
            'subscription_status' => 'active',
        ]);

        $branch = Branch::create([
            'tenant_id' => $tenant->id,
            'name' => 'Central Branch',
            'code' => 'CB1',
            'is_active' => true,
        ]);

        $admin = User::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'role' => 'admin', 'name' => 'Admin Boss']);
        $manager = User::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'role' => 'manager', 'name' => 'Sarah Manager']);
        $accountant = User::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'role' => 'accountant', 'name' => 'Paul Accountant']);
        $cashier = User::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'role' => 'cashier', 'name' => 'Fortunate Cashier']);

        Attendance::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'user_id' => $cashier->id,
            'date' => '2026-12-09',
            'check_in' => '07:15:00',
            'check_out' => '18:15:00',
            'hours_worked' => 11.0,
            'clock_in_method' => 'fingerprint',
            'clock_out_method' => 'qr',
            'status' => 'late',
        ]);

        // Cashier is blocked
        $this->actingAs($cashier)
            ->get(route('attendance.biometrics.export_attendance_pdf'))
            ->assertForbidden();

        // Admin, Manager, Accountant all receive a valid PDF
        foreach ([$admin, $manager, $accountant] as $actor) {
            $res = $this->actingAs($actor)->get(route('attendance.biometrics.export_attendance_pdf'));
            $res->assertOk();
            $res->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringContainsString('.pdf', (string) $res->headers->get('Content-Disposition'));

            $pdf = $res->getContent();
            $this->assertStringStartsWith('%PDF-1.4', $pdf);
            $this->assertStringEndsWith("%%EOF\n", $pdf);
            $this->assertStringContainsString('APEX PHARMACY UGANDA', $pdf);
            $this->assertStringContainsString('Fortunate Cashier', $pdf);
            $this->assertStringContainsString('2026-12-09', $pdf);
            $this->assertStringContainsString('11.00h', $pdf);
            $this->assertStringContainsString('LATE', $pdf);
            $this->assertStringContainsString('Page 1 of 1', $pdf);
        }
    }

    public function test_pdf_export_supports_multipage_pagination_and_date_filters_and_tenant_isolation(): void
    {
        $tenantA = Tenant::create(['name' => 'Tenant Alpha', 'business_type' => 'retail', 'subscription_status' => 'active']);
        $tenantB = Tenant::create(['name' => 'Tenant Beta', 'business_type' => 'retail', 'subscription_status' => 'active']);

        $branchA = Branch::create(['tenant_id' => $tenantA->id, 'name' => 'Alpha HQ', 'code' => 'A1', 'is_active' => true]);
        $branchB = Branch::create(['tenant_id' => $tenantB->id, 'name' => 'Beta HQ', 'code' => 'B1', 'is_active' => true]);

        $adminA = User::factory()->create(['tenant_id' => $tenantA->id, 'branch_id' => $branchA->id, 'role' => 'admin', 'name' => 'Alpha Admin']);
        $staffB = User::factory()->create(['tenant_id' => $tenantB->id, 'branch_id' => $branchB->id, 'role' => 'cashier', 'name' => 'Beta Secret Worker']);

        Attendance::create([
            'tenant_id' => $tenantB->id,
            'branch_id' => $branchB->id,
            'user_id' => $staffB->id,
            'date' => '2026-12-09',
            'check_in' => '08:00:00',
            'status' => 'present',
        ]);

        // Create 35 rows across two date buckets in Tenant A (exceeds single landscape page capacity)
        for ($i = 1; $i <= 35; $i++) {
            $worker = User::factory()->create([
                'tenant_id' => $tenantA->id,
                'branch_id' => $branchA->id,
                'role' => 'cashier',
                'name' => sprintf('Worker-%02d', $i),
            ]);

            $date = $i <= 34
                ? Carbon::create(2026, 12, 1)->addDays($i % 8)->toDateString()
                : '2026-11-15';

            Attendance::create([
                'tenant_id' => $tenantA->id,
                'branch_id' => $branchA->id,
                'user_id' => $worker->id,
                'date' => $date,
                'check_in' => '06:55:00',
                'check_out' => '17:55:00',
                'hours_worked' => 11.0,
                'status' => 'present',
            ]);
        }

        // Cross-tenant attempt (?tenant_id=Tenant B) must still isolate to Tenant A
        $fullRes = $this->actingAs($adminA)
            ->get(route('attendance.biometrics.export_attendance_pdf', ['tenant_id' => $tenantB->id]));
        $fullRes->assertOk();
        $fullPdf = $fullRes->getContent();

        $this->assertStringContainsString('Page 1 of 2', $fullPdf);
        $this->assertStringContainsString('Page 2 of 2', $fullPdf);
        $this->assertStringNotContainsString('Beta Secret Worker', $fullPdf);
        $this->assertStringContainsString('Worker-01', $fullPdf);
        $this->assertStringContainsString('Worker-35', $fullPdf);

        // Date range filter (December only) must exclude Worker-35 (2026-11-15)
        $filteredRes = $this->actingAs($adminA)
            ->get(route('attendance.biometrics.export_attendance_pdf', [
                'date_from' => '2026-12-01',
                'date_to' => '2026-12-10',
            ]));
        $filteredRes->assertOk();
        $filteredPdf = $filteredRes->getContent();

        $this->assertStringContainsString('Worker-01', $filteredPdf);
        $this->assertStringNotContainsString('Worker-35', $filteredPdf);

        // Exact month filter (November only) includes only Worker-35
        $novRes = $this->actingAs($adminA)
            ->get(route('attendance.biometrics.export_attendance_pdf', [
                'month' => '2026-11',
            ]));
        $novRes->assertOk();
        $novPdf = $novRes->getContent();

        $this->assertStringContainsString('Worker-35', $novPdf);
        $this->assertStringNotContainsString('Worker-01', $novPdf);
    }
}
