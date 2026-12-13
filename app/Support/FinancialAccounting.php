<?php

namespace App\Support;

use App\Models\Expense;
use App\Models\PayrollRun;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\SalaryAdvance;
use App\Models\Sale;
use Carbon\Carbon;

class FinancialAccounting
{
    public static function isSalaryExpenseCategory(?string $category): bool
    {
        $norm = mb_strtolower(trim((string) $category));

        return in_array($norm, ['salaries', 'salary', 'wages', 'payroll'], true);
    }

    /**
     * Split manual Expense records into non-salary operating expenses vs manual salary entries.
     *
     * @return array{non_salary: float, manual_salary: float, all_raw: float}
     */
    public static function splitExpenses(
        ?int $tenantId,
        ?Carbon $start = null,
        ?Carbon $end = null,
        int|string|null $branchId = null
    ): array {
        if (!$tenantId) {
            return ['non_salary' => 0.0, 'manual_salary' => 0.0, 'all_raw' => 0.0];
        }

        $query = Expense::withoutGlobalScopes()
            ->where('tenant_id', $tenantId);

        if ($start && $end) {
            $query->whereDate('expense_date', '>=', $start->toDateString())
                ->whereDate('expense_date', '<=', $end->toDateString());
        }

        if ($branchId !== null && $branchId !== '' && $branchId !== 'all') {
            $query->where('branch_id', (int) $branchId);
        }

        $nonSalary = 0.0;
        $manualSalary = 0.0;

        foreach ($query->get(['category', 'amount']) as $row) {
            $amt = (float) $row->amount;
            if (self::isSalaryExpenseCategory($row->category)) {
                $manualSalary += $amt;
            } else {
                $nonSalary += $amt;
            }
        }

        $nonSalary = round($nonSalary, 2);
        $manualSalary = round($manualSalary, 2);

        return [
            'non_salary' => $nonSalary,
            'manual_salary' => $manualSalary,
            'all_raw' => round($nonSalary + $manualSalary, 2),
        ];
    }

    /**
     * Aggregate approved/journaled payroll expenses, unpaid liabilities, and disbursed cash.
     *
     * @return array{
     *     payroll_expense: float,
     *     salaries_payable: float,
     *     statutory_payable: float,
     *     paid_salaries_cash: float,
     *     paid_statutory_cash: float,
     *     paid_cash_total: float
     * }
     */
    public static function payrollTotals(
        ?int $tenantId,
        ?Carbon $start = null,
        ?Carbon $end = null,
        int|string|null $branchId = null
    ): array {
        if (!$tenantId) {
            return [
                'payroll_expense' => 0.0,
                'salaries_payable' => 0.0,
                'statutory_payable' => 0.0,
                'paid_salaries_cash' => 0.0,
                'paid_statutory_cash' => 0.0,
                'paid_cash_total' => 0.0,
            ];
        }

        $query = PayrollRun::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereIn('status', ['approved', 'journaled'])
            ->withSum('items', 'total_earnings_adjustments');

        if ($start && $end) {
            $query->whereBetween('pay_date', [$start->toDateString(), $end->toDateString()]);
        }

        if ($branchId !== null && $branchId !== '' && $branchId !== 'all') {
            $bId = (int) $branchId;
            $query->where(function ($q) use ($bId) {
                $q->where('branch_id', $bId)->orWhereNull('branch_id');
            });
        }

        $payrollExpense = 0.0;
        $salariesPayable = 0.0;
        $statutoryPayable = 0.0;
        $paidSalariesCash = 0.0;
        $paidStatutoryCash = 0.0;

        foreach ($query->get() as $run) {
            $adj = (float) ($run->items_sum_total_earnings_adjustments ?? 0.0);
            $netGross = max(0.0, (float) $run->total_gross - $adj);
            $employerContrib = (float) $run->total_social_security_employer + (float) $run->total_housing_levy_employer;
            $payrollExpense += ($netGross + $employerContrib);

            $netPay = (float) $run->total_net;
            $statTotal = $run->statutoryLiabilityTotal();

            if ($run->paid_at !== null) {
                $paidSalariesCash += $netPay;
            } else {
                $salariesPayable += $netPay;
            }

            if ($run->statutory_paid_at !== null) {
                $paidStatutoryCash += $statTotal;
            } else {
                $statutoryPayable += $statTotal;
            }
        }

        $paidSalariesCash = round($paidSalariesCash, 2);
        $paidStatutoryCash = round($paidStatutoryCash, 2);

        return [
            'payroll_expense' => round($payrollExpense, 2),
            'salaries_payable' => round($salariesPayable, 2),
            'statutory_payable' => round($statutoryPayable, 2),
            'paid_salaries_cash' => $paidSalariesCash,
            'paid_statutory_cash' => $paidStatutoryCash,
            'paid_cash_total' => round($paidSalariesCash + $paidStatutoryCash, 2),
        ];
    }

    /**
     * Combine store operating expenses with approved payroll costs without double-counting
     * manual "salaries" expense rows.
     *
     * @return array{
     *     non_salary_expenses: float,
     *     manual_salary_expenses: float,
     *     payroll_run_expense: float,
     *     effective_payroll_expense: float,
     *     total_operating_expenses: float
     * }
     */
    public static function combinedOperatingExpenses(
        ?int $tenantId,
        ?Carbon $start = null,
        ?Carbon $end = null,
        int|string|null $branchId = null
    ): array {
        $exp = self::splitExpenses($tenantId, $start, $end, $branchId);
        $pay = self::payrollTotals($tenantId, $start, $end, $branchId);

        $effectivePayroll = round(max($exp['manual_salary'], $pay['payroll_expense']), 2);

        return [
            'non_salary_expenses' => $exp['non_salary'],
            'manual_salary_expenses' => $exp['manual_salary'],
            'payroll_run_expense' => $pay['payroll_expense'],
            'effective_payroll_expense' => $effectivePayroll,
            'total_operating_expenses' => round($exp['non_salary'] + $effectivePayroll, 2),
        ];
    }

    /**
     * Compute the Corporate Balance Sheet including Salaries Payable and
     * Payroll Statutory Payables (PAYE, NSSF, SHIF, Housing Levy).
     *
     * @return array{
     *     cash_on_hand: float,
     *     customer_debts_receivable: float,
     *     inventory_valuation_cost: float,
     *     salary_advances_receivable: float,
     *     total_current_assets: float,
     *     accounts_payable_suppliers: float,
     *     tax_payable_government: float,
     *     salaries_payable: float,
     *     payroll_statutory_payable: float,
     *     total_current_liabilities: float,
     *     owners_equity: float,
     *     total_liabilities_and_equity: float
     * }
     */
    public static function balanceSheet(?int $tenantId): array
    {
        if (!$tenantId) {
            return [
                'cash_on_hand' => 0.0,
                'customer_debts_receivable' => 0.0,
                'inventory_valuation_cost' => 0.0,
                'salary_advances_receivable' => 0.0,
                'total_current_assets' => 0.0,
                'accounts_payable_suppliers' => 0.0,
                'tax_payable_government' => 0.0,
                'salaries_payable' => 0.0,
                'payroll_statutory_payable' => 0.0,
                'total_current_liabilities' => 0.0,
                'owners_equity' => 0.0,
                'total_liabilities_and_equity' => 0.0,
            ];
        }

        $totalSalesCashPaid = (float) Sale::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->sum('amount_paid');

        $totalVendorPOPaid = (float) PurchaseOrder::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->sum('amount_paid');

        $exp = self::splitExpenses($tenantId);
        $pay = self::payrollTotals($tenantId);
        $effectiveSalaryCashOutflow = max($exp['manual_salary'], $pay['paid_cash_total']);

        $totalAdvancesIssued = round((float) SalaryAdvance::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereIn('status', ['pending', 'recovered'])
            ->sum('amount'), 2);

        $salaryAdvancesReceivable = round((float) SalaryAdvance::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('status', 'pending')
            ->sum('amount'), 2);

        $cashOnHand = max(0.0, round(
            $totalSalesCashPaid - $exp['non_salary'] - $effectiveSalaryCashOutflow - $totalVendorPOPaid - $totalAdvancesIssued,
            2
        ));

        $customerDebtsReceivable = round((float) (Sale::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->where(function ($q) {
                $q->where('payment_status', 'unpaid')->orWhere('payment_method', 'debt');
            })
            ->selectRaw('SUM(total - amount_paid) as tot_debt')
            ->value('tot_debt') ?: 0.0), 2);

        $inventoryValuationCost = round((float) (Product::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->selectRaw('SUM(quantity * cost) as tot_cost')
            ->value('tot_cost') ?: 0.0), 2);

        $totalCurrentAssets = round($cashOnHand + $customerDebtsReceivable + $inventoryValuationCost + $salaryAdvancesReceivable, 2);

        $accountsPayableSuppliers = round((float) (PurchaseOrder::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->selectRaw('SUM(total_cost - amount_paid) as tot_ap')
            ->value('tot_ap') ?: 0.0), 2);

        $taxPayableGovernment = round((float) Sale::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->sum('tax'), 2);

        $salariesPayable = $pay['salaries_payable'];
        $payrollStatutoryPayable = $pay['statutory_payable'];

        $totalCurrentLiabilities = round(
            $accountsPayableSuppliers + $taxPayableGovernment + $salariesPayable + $payrollStatutoryPayable,
            2
        );

        $ownersEquity = round($totalCurrentAssets - $totalCurrentLiabilities, 2);
        $totalLiabilitiesAndEquity = round($totalCurrentLiabilities + $ownersEquity, 2);

        return [
            'cash_on_hand' => $cashOnHand,
            'customer_debts_receivable' => $customerDebtsReceivable,
            'inventory_valuation_cost' => $inventoryValuationCost,
            'salary_advances_receivable' => $salaryAdvancesReceivable,
            'total_current_assets' => $totalCurrentAssets,
            'accounts_payable_suppliers' => $accountsPayableSuppliers,
            'tax_payable_government' => $taxPayableGovernment,
            'salaries_payable' => $salariesPayable,
            'payroll_statutory_payable' => $payrollStatutoryPayable,
            'total_current_liabilities' => $totalCurrentLiabilities,
            'owners_equity' => $ownersEquity,
            'total_liabilities_and_equity' => $totalLiabilitiesAndEquity,
        ];
    }
}
