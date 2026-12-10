<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Currency;
use App\Models\EmployeePayrollProfile;
use App\Models\Expense;
use App\Models\PayrollRun;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PayrollFinancialStatementsTest extends TestCase
{
    use RefreshDatabase;

    public function test_payroll_flows_to_tpla_dashboard_and_balance_sheet_without_double_counting_and_clears_when_paid(): void
    {
        $tenant = Tenant::create([
            'name' => 'Accounting Accuracy Store',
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
            'name' => 'Main',
            'code' => 'MN',
            'is_active' => true,
        ]);

        $admin = User::factory()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'role' => 'admin',
            'name' => 'Owner Admin',
        ]);

        $staff = User::factory()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'role' => 'cashier',
            'name' => 'Grace Staff',
        ]);

        EmployeePayrollProfile::create([
            'tenant_id' => $tenant->id,
            'user_id' => $staff->id,
            'branch_id' => $branch->id,
            'pay_type' => 'salaried',
            'base_salary' => 1000000,
            'hourly_rate' => 0,
            'commission_rate_percent' => 0,
            'payment_method' => 'cash',
            'is_active' => true,
        ]);

        // Seed cash sales of 5,000,000 and non-salary utility expense of 200,000
        Sale::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'user_id' => $admin->id,
            'subtotal' => 5000000,
            'discount' => 0,
            'tax' => 0,
            'total' => 5000000,
            'currency_code' => 'UGX',
            'exchange_rate' => 1,
            'amount_paid' => 5000000,
            'change_amount' => 0,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);

        Expense::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'user_id' => $admin->id,
            'category' => 'utilities',
            'description' => 'Power Bill',
            'amount' => 200000,
            'expense_date' => now()->toDateString(),
        ]);

        // Create & approve payroll run (Draft should NOT hit TPLA/BS; Approved MUST)
        $this->actingAs($admin)->post(route('payroll.runs.store'), [
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'pay_date' => now()->endOfMonth()->toDateString(),
            'branch_id' => $branch->id,
        ])->assertRedirect();

        $run = PayrollRun::firstOrFail();

        // While draft, Balance Sheet has 0 Salaries Payable
        $draftBs = $this->actingAs($admin)->get(route('reports.index'))->viewData('formalBalanceSheet');
        $this->assertEquals(0.0, $draftBs['salaries_payable']);
        $this->assertEquals(0.0, $draftBs['payroll_statutory_payable']);

        // Approve & Lock run
        $this->actingAs($admin)->post(route('payroll.runs.approve', $run))->assertRedirect();
        $run->refresh();

        $expectedPayrollExpense = round($run->total_gross + $run->total_social_security_employer + $run->total_housing_levy_employer, 2);
        $expectedStatutory = $run->statutoryLiabilityTotal();

        // Also log a manual "salaries" expense (500,000) — must NOT double-count with approved payroll run
        Expense::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'user_id' => $admin->id,
            'category' => 'salaries',
            'description' => 'Manual salary entry',
            'amount' => 500000,
            'expense_date' => now()->toDateString(),
        ]);

        // Dashboard reflects combined Operating Expenses without double-counting manual salaries
        $dashRes = $this->actingAs($admin)->get(route('sales'));
        $dashRes->assertOk();
        $this->assertEquals(round(200000 + $expectedPayrollExpense, 2), (float) $dashRes->viewData('totalExpenses'));
        $this->assertEquals($run->total_net, (float) $dashRes->viewData('salariesPayableAmount'));
        $this->assertEquals($expectedStatutory, (float) $dashRes->viewData('payrollStatutoryPayableAmount'));

        // Reports TPLA & Balance Sheet while unpaid
        $repRes = $this->actingAs($admin)->get(route('reports.index'));
        $tpla = $repRes->viewData('tplaReport');
        $bs = $repRes->viewData('formalBalanceSheet');

        $this->assertEquals(200000.0, $tpla['store_non_salary_expenses']);
        $this->assertEquals($expectedPayrollExpense, $tpla['payroll_salaries_expense']);
        $this->assertEquals(round(200000 + $expectedPayrollExpense, 2), $tpla['total_operating_expenses']);

        $this->assertEquals($run->total_net, $bs['salaries_payable']);
        $this->assertEquals($expectedStatutory, $bs['payroll_statutory_payable']);
        $this->assertEquals($bs['total_current_assets'], $bs['total_liabilities_and_equity']);

        // Mark Salaries Paid -> clears Salaries Payable and deducts net pay from Cash on Hand
        $this->actingAs($admin)->post(route('payroll.runs.mark_paid', $run))->assertRedirect();
        $bsAfterPaid = $this->actingAs($admin)->get(route('reports.index'))->viewData('formalBalanceSheet');

        $this->assertEquals(0.0, $bsAfterPaid['salaries_payable']);
        $this->assertEquals($expectedStatutory, $bsAfterPaid['payroll_statutory_payable']);
        $expectedCashAfterSalaries = round(5000000 - 200000 - max(500000, $run->total_net), 2);
        $this->assertEquals($expectedCashAfterSalaries, $bsAfterPaid['cash_on_hand']);
        $this->assertEquals($bsAfterPaid['total_current_assets'], $bsAfterPaid['total_liabilities_and_equity']);

        // Mark Statutory Remitted -> clears PAYE/NSSF Payable and deducts statutory total from Cash on Hand
        $this->actingAs($admin)->post(route('payroll.runs.mark_statutory_paid', $run))->assertRedirect();
        $bsAfterStat = $this->actingAs($admin)->get(route('reports.index'))->viewData('formalBalanceSheet');

        $this->assertEquals(0.0, $bsAfterStat['salaries_payable']);
        $this->assertEquals(0.0, $bsAfterStat['payroll_statutory_payable']);
        $expectedCashAfterAll = round(5000000 - 200000 - max(500000, $run->total_net + $expectedStatutory), 2);
        $this->assertEquals($expectedCashAfterAll, $bsAfterStat['cash_on_hand']);
        $this->assertEquals($bsAfterStat['total_current_assets'], $bsAfterStat['total_liabilities_and_equity']);
    }
}
