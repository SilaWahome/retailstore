<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\EmployeePayrollProfile;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PayrollPayslipPrintTest extends TestCase
{
    use RefreshDatabase;

    public function test_payslip_view_renders_premise_logo_letterhead_and_document_only_print_isolation(): void
    {
        $tenant = Tenant::create([
            'name' => 'Victoria Grand Hotel',
            'business_name' => 'Victoria Hospitality Ltd',
            'logo' => 'logos/hotel-logo.png',
            'location' => 'Plot 14 Entebbe Road, Kampala',
            'phone' => '+256700555999',
            'business_type' => 'hotel',
            'subscription_status' => 'active',
        ]);

        $branch = Branch::create([
            'tenant_id' => $tenant->id,
            'name' => 'Lakeside Wing',
            'code' => 'LSW',
            'address' => 'Plot 14 Entebbe Road, Entebbe',
            'phone' => '+256700555888',
            'is_active' => true,
        ]);

        $manager = User::factory()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'role' => 'manager',
            'name' => 'Alice Manager',
        ]);

        $staff = User::factory()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'role' => 'cashier',
            'name' => 'Fortunate Server',
        ]);

        $otherStaff = User::factory()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'role' => 'cashier',
            'name' => 'Peter Other',
        ]);

        EmployeePayrollProfile::create([
            'tenant_id' => $tenant->id,
            'user_id' => $staff->id,
            'branch_id' => $branch->id,
            'pay_type' => 'salaried',
            'base_salary' => 600000,
            'hourly_rate' => 0,
            'commission_rate_percent' => 0,
            'payment_method' => 'cash',
            'is_active' => true,
        ]);

        $this->actingAs($manager)
            ->post(route('payroll.runs.store'), [
                'period_start' => '2026-12-01',
                'period_end' => '2026-12-31',
                'pay_date' => '2026-12-31',
                'branch_id' => $branch->id,
            ])
            ->assertRedirect();

        $run = \App\Models\PayrollRun::firstOrFail();
        $item = \App\Models\PayrollRunItem::where('payroll_run_id', $run->id)
            ->where('user_id', $staff->id)
            ->firstOrFail();

        $res = $this->actingAs($manager)->get(route('payroll.payslip.show', $item));
        $res->assertOk();

        $res->assertSee('storage/logos/hotel-logo.png', false);
        $res->assertSee('Victoria Grand Hotel');
        $res->assertSee('Victoria Hospitality Ltd');
        $res->assertSee('Lakeside Wing');
        $res->assertSee('Plot 14 Entebbe Road, Entebbe');
        $res->assertSee('+256700555888');
        $res->assertSee('id="payslip-document"', false);
        $res->assertSee('printPayStubDocument()', false);
        $res->assertSee('@media print', false);
        $res->assertSee('.main-content > *:not(#payslip-document)', false);
        $res->assertSee('Official Pay Stub');
        $res->assertSee('Fortunate Server');

        // Unrelated staff member in same tenant cannot view someone else's payslip
        $this->actingAs($otherStaff)
            ->get(route('payroll.payslip.show', $item))
            ->assertForbidden();
    }
}
