<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Currency;
use App\Models\EmployeePayrollProfile;
use App\Models\PayrollAuditLog;
use App\Models\PayrollRun;
use App\Models\PayrollRunItem;
use App\Models\Product;
use App\Models\SalaryAdvance;
use App\Models\Sale;
use App\Models\Tenant;
use App\Models\User;
use App\Support\FinancialAccounting;
use App\Support\ServerAttribution;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalaryAdvanceAndAdjustmentTest extends TestCase
{
    use RefreshDatabase;

    private function seedTenantWithAdminAndStaff(): array
    {
        $tenant = Tenant::create([
            'name' => 'Advance & Salary Test Store',
            'business_type' => 'retail',
            'subscription_status' => 'active',
        ]);

        Currency::create([
            'tenant_id' => $tenant->id,
            'code' => 'UGX',
            'symbol' => 'UGX',
            'exchange_rate' => 1,
            'is_base' => true,
        ]);

        $branch = Branch::create([
            'tenant_id' => $tenant->id,
            'name' => 'Main Branch',
            'code' => 'MB1',
            'is_active' => true,
        ]);

        $admin = User::factory()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'role' => 'admin',
            'name' => 'Store Owner',
        ]);

        $staff = User::factory()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'role' => 'cashier',
            'name' => 'Grace Cashier',
            'password' => 'secret123',
        ]);

        return compact('tenant', 'branch', 'admin', 'staff');
    }

    public function test_default_sales_commission_is_zero_unless_explicitly_configured(): void
    {
        ['tenant' => $tenant, 'branch' => $branch, 'admin' => $admin, 'staff' => $staff] = $this->seedTenantWithAdminAndStaff();

        $profile = EmployeePayrollProfile::create([
            'tenant_id' => $tenant->id,
            'user_id' => $staff->id,
            'branch_id' => $branch->id,
            'pay_type' => 'salaried',
            'base_salary' => 400000,
            'hourly_rate' => 0,
            'commission_rate_percent' => 0,
            'payment_method' => 'cash',
            'annual_leave_days' => 21,
            'leave_balance_days' => 21,
            'default_pretax_deduction' => 0,
            'default_posttax_deduction' => 0,
            'is_active' => true,
        ]);

        Sale::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'user_id' => $staff->id,
            'currency_code' => 'UGX',
            'subtotal' => 50000,
            'tax' => 0,
            'total' => 50000,
            'amount_paid' => 50000,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);

        Sale::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'user_id' => $admin->id,
            'served_by_name' => 'Floor Waitress',
            'currency_code' => 'UGX',
            'subtotal' => 20000,
            'tax' => 0,
            'total' => 20000,
            'amount_paid' => 20000,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);

        $summary = ServerAttribution::staffPerformanceSummary($tenant->id);
        $cashierRow = $summary->firstWhere('staff_name', 'Grace Cashier');
        $waitressRow = $summary->firstWhere('staff_name', 'Floor Waitress');

        $this->assertNotNull($cashierRow);
        $this->assertSame(0.0, (float) $cashierRow->commission_rate);
        $this->assertSame(0.0, (float) $cashierRow->commission_earned);

        $this->assertNotNull($waitressRow);
        $this->assertSame(0.0, (float) $waitressRow->commission_rate);
        $this->assertSame(0.0, (float) $waitressRow->commission_earned);

        // Mobile API tickets summary also respects 0% default commission
        $mobileRes = $this->postJson('/api/mobile/login', [
            'email' => $staff->email,
            'password' => 'secret123',
        ])->assertOk();
        $mobileRes->assertJsonPath('tickets_summary.commission_rate', 0);
        $mobileRes->assertJsonPath('tickets_summary.month_commission', 0);

        // Explicitly configuring 5% commission calculates 5%
        $profile->update(['commission_rate_percent' => 5.0]);
        $updatedSummary = ServerAttribution::staffPerformanceSummary($tenant->id);
        $updatedCashierRow = $updatedSummary->firstWhere('staff_name', 'Grace Cashier');
        $this->assertSame(5.0, (float) $updatedCashierRow->commission_rate);
        $this->assertSame(2500.0, (float) $updatedCashierRow->commission_earned);
    }

    public function test_salary_advance_issuance_balance_sheet_impact_auto_recovery_and_cancellation(): void
    {
        ['tenant' => $tenant, 'branch' => $branch, 'admin' => $admin, 'staff' => $staff] = $this->seedTenantWithAdminAndStaff();

        EmployeePayrollProfile::create([
            'tenant_id' => $tenant->id,
            'user_id' => $staff->id,
            'branch_id' => $branch->id,
            'pay_type' => 'salaried',
            'base_salary' => 500000,
            'hourly_rate' => 0,
            'commission_rate_percent' => 0,
            'payment_method' => 'cash',
            'annual_leave_days' => 21,
            'leave_balance_days' => 21,
            'default_pretax_deduction' => 0,
            'default_posttax_deduction' => 0,
            'is_active' => true,
        ]);

        // Seed initial cash from a paid sale
        Sale::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'user_id' => $admin->id,
            'currency_code' => 'UGX',
            'subtotal' => 1000000,
            'tax' => 0,
            'total' => 1000000,
            'amount_paid' => 1000000,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);

        // Issue a 150,000 salary advance
        $this->actingAs($admin)->post(route('payroll.advances.store'), [
            'user_id' => $staff->id,
            'branch_id' => $branch->id,
            'amount' => 150000,
            'advance_date' => now()->toDateString(),
            'payment_method' => 'cash',
            'reference' => 'ADV-001',
            'reason' => 'Medical emergency',
        ])->assertRedirect(route('payroll.index', ['tab' => 'advances']));

        $bsAfterAdvance = FinancialAccounting::balanceSheet($tenant->id);
        $this->assertSame(850000.0, $bsAfterAdvance['cash_on_hand']);
        $this->assertSame(150000.0, $bsAfterAdvance['salary_advances_receivable']);
        $this->assertSame(1000000.0, $bsAfterAdvance['total_current_assets']);

        // Issue & cancel a second advance
        $this->actingAs($admin)->post(route('payroll.advances.store'), [
            'user_id' => $staff->id,
            'branch_id' => $branch->id,
            'amount' => 50000,
            'advance_date' => now()->toDateString(),
            'payment_method' => 'cash',
            'reference' => 'ADV-002',
            'reason' => 'Mistaken entry',
        ])->assertRedirect(route('payroll.index', ['tab' => 'advances']));

        $cancelledAdv = SalaryAdvance::where('reference', 'ADV-002')->firstOrFail();
        $this->actingAs($admin)->post(route('payroll.advances.cancel', $cancelledAdv))
            ->assertRedirect(route('payroll.index', ['tab' => 'advances']));

        $this->assertSame('cancelled', $cancelledAdv->fresh()->status);

        // Issue & cancel an advance with no reason provided (null/omitted)
        $this->actingAs($admin)->post(route('payroll.advances.store'), [
            'user_id' => $staff->id,
            'branch_id' => $branch->id,
            'amount' => 25000,
            'advance_date' => now()->toDateString(),
            'payment_method' => 'cash',
            'reference' => 'ADV-NO-REASON',
        ])->assertRedirect(route('payroll.index', ['tab' => 'advances']));

        $noReasonAdv = SalaryAdvance::where('reference', 'ADV-NO-REASON')->firstOrFail();
        $this->actingAs($admin)->post(route('payroll.advances.cancel', $noReasonAdv))
            ->assertRedirect(route('payroll.index', ['tab' => 'advances']));

        // Creating a pay run auto-pulls only the pending 150,000 advance
        $this->actingAs($admin)->post(route('payroll.runs.store'), [
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'pay_date' => now()->toDateString(),
            'branch_id' => $branch->id,
        ])->assertRedirect();

        $run = PayrollRun::where('tenant_id', $tenant->id)->latest('id')->firstOrFail();
        $item = PayrollRunItem::where('payroll_run_id', $run->id)->where('user_id', $staff->id)->firstOrFail();
        $this->assertSame(150000.0, (float) $item->salary_advances);

        // Approving the run marks the pending advance as recovered and clears the receivable asset
        $this->actingAs($admin)->post(route('payroll.runs.approve', $run))
            ->assertRedirect(route('payroll.runs.show', $run));

        $recoveredAdv = SalaryAdvance::where('reference', 'ADV-001')->firstOrFail();
        $this->assertSame('recovered', $recoveredAdv->status);
        $this->assertSame($run->id, $recoveredAdv->payroll_run_id);

        $bsAfterApprove = FinancialAccounting::balanceSheet($tenant->id);
        $this->assertSame(0.0, $bsAfterApprove['salary_advances_receivable']);
        $this->assertSame(850000.0, $bsAfterApprove['cash_on_hand']);
    }

    public function test_salary_adjustment_on_profile_and_draft_payroll_run_item(): void
    {
        ['tenant' => $tenant, 'branch' => $branch, 'admin' => $admin, 'staff' => $staff] = $this->seedTenantWithAdminAndStaff();

        // Initial profile save
        $this->actingAs($admin)->post(route('payroll.profiles.store'), [
            'user_id' => $staff->id,
            'branch_id' => $branch->id,
            'pay_type' => 'salaried',
            'base_salary' => 400000,
            'hourly_rate' => 0,
            'commission_rate_percent' => 0,
            'payment_method' => 'bank_transfer',
            'annual_leave_days' => 21,
            'leave_balance_days' => 21,
            'default_pretax_deduction' => 0,
            'default_posttax_deduction' => 0,
            'is_active' => 1,
        ])->assertRedirect(route('payroll.index', ['tab' => 'profiles']));

        // Adjust profile salary with reason
        $this->actingAs($admin)->post(route('payroll.profiles.store'), [
            'user_id' => $staff->id,
            'branch_id' => $branch->id,
            'pay_type' => 'salaried',
            'base_salary' => 500000,
            'hourly_rate' => 0,
            'commission_rate_percent' => 0,
            'payment_method' => 'bank_transfer',
            'annual_leave_days' => 21,
            'leave_balance_days' => 21,
            'default_pretax_deduction' => 0,
            'default_posttax_deduction' => 0,
            'is_active' => 1,
            'salary_adjustment_reason' => 'Annual increment',
        ])->assertRedirect(route('payroll.index', ['tab' => 'profiles']));

        $profile = EmployeePayrollProfile::where('tenant_id', $tenant->id)->where('user_id', $staff->id)->firstOrFail();
        $this->assertSame(500000.0, (float) $profile->base_salary);

        $audit = PayrollAuditLog::where('tenant_id', $tenant->id)
            ->where('action', 'profile_saved')
            ->latest('id')
            ->firstOrFail();
        $this->assertSame(400000, $audit->details['previous_base_salary']);
        $this->assertSame(500000, $audit->details['new_base_salary']);
        $this->assertSame('Annual increment', $audit->details['salary_adjustment_reason']);

        // Create pay run and adjust base_salary directly on the run item
        $this->actingAs($admin)->post(route('payroll.runs.store'), [
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'pay_date' => now()->toDateString(),
            'branch_id' => $branch->id,
        ])->assertRedirect();

        $run = PayrollRun::where('tenant_id', $tenant->id)->latest('id')->firstOrFail();
        $item = PayrollRunItem::where('payroll_run_id', $run->id)->where('user_id', $staff->id)->firstOrFail();
        $initialGross = (float) $item->gross_pay;

        $this->actingAs($admin)->post(route('payroll.runs.items.update', [$run, $item]), [
            'base_salary' => 600000,
            'hours_worked' => $item->hours_worked,
            'overtime_hours' => 0,
            'unpaid_leave_days' => 0,
            'bonuses' => 0,
            'reimbursements' => 0,
            'retro_adjustment' => 0,
            'pretax_deductions' => 0,
            'posttax_deductions' => 0,
            'payment_method' => 'bank_transfer',
        ])->assertRedirect(route('payroll.runs.show', $run));

        $item->refresh();
        $this->assertSame(600000.0, (float) ($item->profile_snapshot['base_salary'] ?? 0));
        $this->assertGreaterThan($initialGross, (float) $item->gross_pay);
        $this->assertSame(600000.0, (float) $item->gross_pay);
    }

    public function test_staff_profile_card_shows_details_salary_tickets_and_attendance(): void
    {
        ['tenant' => $tenant, 'branch' => $branch, 'admin' => $admin, 'staff' => $staff] = $this->seedTenantWithAdminAndStaff();

        EmployeePayrollProfile::create([
            'tenant_id' => $tenant->id,
            'user_id' => $staff->id,
            'branch_id' => $branch->id,
            'pay_type' => 'salaried',
            'base_salary' => 450000,
            'hourly_rate' => 0,
            'commission_rate_percent' => 0,
            'payment_method' => 'cash',
            'annual_leave_days' => 21,
            'leave_balance_days' => 21,
            'default_pretax_deduction' => 0,
            'default_posttax_deduction' => 0,
            'is_active' => true,
        ]);

        SalaryAdvance::create([
            'tenant_id' => $tenant->id,
            'user_id' => $staff->id,
            'branch_id' => $branch->id,
            'amount' => 50000,
            'advance_date' => now()->toDateString(),
            'payment_method' => 'cash',
            'reason' => 'Transport advance',
            'status' => 'pending',
            'issued_by' => $admin->id,
        ]);

        Sale::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'user_id' => $admin->id,
            'served_by_user_id' => $staff->id,
            'served_by_name' => $staff->name,
            'currency_code' => 'UGX',
            'subtotal' => 75000,
            'tax' => 0,
            'total' => 75000,
            'amount_paid' => 75000,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);

        \App\Models\Attendance::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'user_id' => $staff->id,
            'date' => now()->toDateString(),
            'check_in' => '07:05:00',
            'status' => 'present',
        ]);

        $this->actingAs($admin)->get(route('users.index'))
            ->assertOk()
            ->assertSee('Staff Profile Cards')
            ->assertSee(route('users.show', $staff));

        $this->actingAs($admin)->get(route('users.show', $staff))
            ->assertOk()
            ->assertSee('Grace Cashier')
            ->assertSee('450,000.00')
            ->assertSee('Transport advance')
            ->assertSee('75,000.00')
            ->assertSee('07:05');

        // Cross-tenant admin is blocked
        $otherTenant = Tenant::create([
            'name' => 'Other Business',
            'business_type' => 'retail',
            'subscription_status' => 'active',
        ]);
        $otherAdmin = User::factory()->create([
            'tenant_id' => $otherTenant->id,
            'role' => 'admin',
        ]);

        $this->actingAs($otherAdmin)->get(route('users.show', $staff))->assertForbidden();
    }
}
