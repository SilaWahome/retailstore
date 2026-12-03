<?php

namespace App\Services;

use App\Models\PayrollJournalEntry;
use App\Models\PayrollRun;
use App\Models\PayrollRunItem;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PayrollCalculatorService
{
    public function recalculateItem(
        PayrollRunItem $item,
        array $policy,
        ?PayrollRunItem $previousItem = null,
        array $ytdPrior = ['gross' => 0.0, 'tax' => 0.0, 'net' => 0.0]
    ): PayrollRunItem {
        $snap = $item->profile_snapshot ?? [];
        $payType = $item->pay_type ?: ($snap['pay_type'] ?? 'salaried');
        $baseSalary = (float) ($snap['base_salary'] ?? 0);
        $hourlyRate = (float) ($snap['hourly_rate'] ?? 0);
        $commPct = (float) ($snap['commission_rate_percent'] ?? 0);

        $stdHours = max(1.0, (float) ($policy['standard_monthly_hours'] ?? 160));
        $otMult = (float) ($policy['overtime_multiplier'] ?? 1.5);
        $latePenaltyUnit = (float) ($policy['late_penalty_amount'] ?? 0);
        $taxPct = (float) ($policy['tax_rate_percent'] ?? 0);
        $taxExempt = (float) ($policy['tax_exempt_threshold'] ?? 0);
        $empSsPct = (float) ($policy['social_security_employee_percent'] ?? 0);
        $employerSsPct = (float) ($policy['social_security_employer_percent'] ?? 0);
        $spikePct = (float) ($policy['anomaly_spike_percent'] ?? 25);

        $hoursWorked = (float) $item->hours_worked;
        $overtimeHours = (float) $item->overtime_hours;
        $lateDays = (int) $item->late_days;
        $unpaidLeaveDays = (float) $item->unpaid_leave_days;
        $salesVolume = (float) $item->sales_volume;
        $bonuses = (float) $item->bonuses;
        $reimbursements = (float) $item->reimbursements;
        $retroAdj = (float) $item->retro_adjustment;
        $pretax = (float) $item->pretax_deductions;
        $posttax = (float) $item->posttax_deductions;

        // 1. Base Pay by structure
        $basePay = match ($payType) {
            'hourly' => round($hoursWorked * $hourlyRate, 2),
            'commission' => 0.0,
            'hybrid', 'salaried' => round($baseSalary, 2),
            default => round($baseSalary, 2),
        };

        // 2. Overtime Pay (derive effective hourly rate for salaried/hybrid if hourly_rate is 0)
        $effectiveHourly = $hourlyRate > 0 ? $hourlyRate : ($baseSalary > 0 ? $baseSalary / $stdHours : 0);
        $overtimePay = round($overtimeHours * $effectiveHourly * $otMult, 2);

        // 3. Commission Pay (commission or hybrid)
        $commissionPay = in_array($payType, ['commission', 'hybrid'], true)
            ? round($salesVolume * ($commPct / 100), 2)
            : 0.0;

        // 4. Unpaid Leave Deduction (22 working days per month baseline)
        $dailyRate = $baseSalary > 0 ? ($baseSalary / 22.0) : ($effectiveHourly * 8.0);
        $unpaidLeaveDed = round(max(0, $unpaidLeaveDays) * $dailyRate, 2);

        // 5. Gross Pay & Earnings
        $taxableGrossPool = max(0.0, $basePay + $overtimePay + $commissionPay + $bonuses + $retroAdj - $unpaidLeaveDed);
        $grossPay = round($taxableGrossPool + $reimbursements, 2);

        // 6. Statutory Deductions (reimbursements are non-taxable)
        $ssEmployee = round($taxableGrossPool * ($empSsPct / 100), 2);
        $ssEmployer = round($taxableGrossPool * ($employerSsPct / 100), 2);

        $taxableIncome = round(max(0.0, $taxableGrossPool - $pretax - $ssEmployee), 2);
        $taxableAboveThreshold = max(0.0, $taxableIncome - $taxExempt);
        $incomeTax = round($taxableAboveThreshold * ($taxPct / 100), 2);

        $latePenalty = round($lateDays * $latePenaltyUnit, 2);
        $totalDeductions = round($incomeTax + $ssEmployee + $pretax + $posttax + $latePenalty, 2);
        $netPay = round($grossPay - $totalDeductions, 2);

        // 7. Anomaly Detection
        $anomalies = [];
        if ($payType === 'hourly' && $hoursWorked <= 0) {
            $anomalies[] = 'Missing hours on hourly worker';
        }
        if (in_array($item->payment_method, ['mobile_money', 'bank_transfer'], true) && empty($item->payment_destination)) {
            $anomalies[] = 'Missing payment account/number';
        }
        if ($previousItem && (float) $previousItem->gross_pay > 0 && $spikePct > 0) {
            $deltaPct = (($grossPay - (float) $previousItem->gross_pay) / (float) $previousItem->gross_pay) * 100;
            if ($deltaPct >= $spikePct) {
                $anomalies[] = sprintf('Pay spike +%.1f%% vs previous run', $deltaPct);
            }
        }
        if ($netPay <= 0 && $grossPay > 0) {
            $anomalies[] = 'Net pay is zero or negative';
        }

        $item->fill([
            'base_pay' => $basePay,
            'overtime_pay' => $overtimePay,
            'commission_pay' => $commissionPay,
            'unpaid_leave_deduction' => $unpaidLeaveDed,
            'gross_pay' => $grossPay,
            'taxable_income' => $taxableIncome,
            'income_tax' => $incomeTax,
            'social_security_employee' => $ssEmployee,
            'social_security_employer' => $ssEmployer,
            'late_penalty' => $latePenalty,
            'total_deductions' => $totalDeductions,
            'net_pay' => $netPay,
            'ytd_gross' => round(((float) ($ytdPrior['gross'] ?? 0)) + $grossPay, 2),
            'ytd_tax' => round(((float) ($ytdPrior['tax'] ?? 0)) + $incomeTax, 2),
            'ytd_net' => round(((float) ($ytdPrior['net'] ?? 0)) + $netPay, 2),
            'anomaly_flags' => $anomalies,
        ]);

        return $item;
    }

    public function recalculateRunTotals(PayrollRun $run): void
    {
        $items = $run->items()->get();

        $run->update([
            'total_gross' => round((float) $items->sum('gross_pay'), 2),
            'total_deductions' => round((float) $items->sum('total_deductions'), 2),
            'total_tax' => round((float) $items->sum('income_tax'), 2),
            'total_social_security_employee' => round((float) $items->sum('social_security_employee'), 2),
            'total_social_security_employer' => round((float) $items->sum('social_security_employer'), 2),
            'total_net' => round((float) $items->sum('net_pay'), 2),
        ]);
    }

    /**
     * Post balanced double-entry disbursement journal entries (no real money moved).
     * Strictly idempotent per payroll run.
     */
    public function postDisbursementJournal(PayrollRun $run, int $actorId): array
    {
        if ($run->status === 'journaled' || $run->journal_posted_at !== null) {
            return [
                'already_posted' => true,
                'entries' => $run->journalEntries()->orderBy('id')->get(),
            ];
        }

        if ($run->status !== 'approved') {
            throw new RuntimeException('Payroll run must be approved and locked before posting disbursement journals.');
        }

        $entries = DB::transaction(function () use ($run, $actorId) {
            $run->loadMissing('items');
            $ref = 'JRN-' . $run->run_number;
            $entryDate = $run->pay_date?->toDateString() ?? now()->toDateString();

            $totalGross = round((float) $run->items->sum('gross_pay'), 2);
            $totalEmployerSs = round((float) $run->items->sum('social_security_employer'), 2);
            $totalEmpSs = round((float) $run->items->sum('social_security_employee'), 2);
            $totalTax = round((float) $run->items->sum('income_tax'), 2);
            $totalNet = round((float) $run->items->sum('net_pay'), 2);
            $totalOtherDed = round($totalGross - $totalTax - $totalEmpSs - $totalNet, 2);

            $rows = [];

            if ($totalGross > 0) {
                $rows[] = $this->createJournalRow($run, $actorId, $entryDate, $ref, "run-{$run->id}-dr-salaries", '5100', 'Salaries, Wages & Commissions Expense', null, $totalGross, 0, "Gross payroll for {$run->run_number}");
            }

            if ($totalEmployerSs > 0) {
                $rows[] = $this->createJournalRow($run, $actorId, $entryDate, $ref, "run-{$run->id}-dr-employer-ss", '5110', 'Employer Social Security Contribution Expense', null, $totalEmployerSs, 0, "Employer SS contribution for {$run->run_number}");
            }

            if ($totalTax > 0) {
                $rows[] = $this->createJournalRow($run, $actorId, $entryDate, $ref, "run-{$run->id}-cr-tax", '2200', 'Income Tax (PAYE) Payable', null, 0, $totalTax, "Statutory income tax withheld ({$run->run_number})");
            }

            $totalSsPayable = round($totalEmpSs + $totalEmployerSs, 2);
            if ($totalSsPayable > 0) {
                $rows[] = $this->createJournalRow($run, $actorId, $entryDate, $ref, "run-{$run->id}-cr-ss", '2210', 'Social Security Fund Payable (Employee + Employer)', null, 0, $totalSsPayable, "Combined SS liability ({$run->run_number})");
            }

            if ($totalOtherDed > 0) {
                $rows[] = $this->createJournalRow($run, $actorId, $entryDate, $ref, "run-{$run->id}-cr-other-ded", '2220', 'Payroll Deductions, Benefits & Penalties Payable', null, 0, $totalOtherDed, "Non-tax payroll deductions ({$run->run_number})");
            }

            // Net payable liability grouped by selected disbursement payment method (journal-only, no disbursement executed)
            $byMethod = $run->items->groupBy('payment_method');
            foreach ($byMethod as $method => $groupItems) {
                $methodNet = round((float) $groupItems->sum('net_pay'), 2);
                if ($methodNet <= 0) {
                    continue;
                }

                [$acctCode, $acctName] = match ($method) {
                    'mobile_money' => ['2110', 'Net Wages Payable — Mobile Money Batch (Unpaid Journal)'],
                    'bank_transfer' => ['2120', 'Net Wages Payable — Bank Transfer Batch (Unpaid Journal)'],
                    'cash' => ['2130', 'Net Wages Payable — Cash Envelope (Unpaid Journal)'],
                    'cheque' => ['2140', 'Net Wages Payable — Cheque (Unpaid Journal)'],
                    default => ['2190', 'Net Wages Payable — ' . ucfirst(str_replace('_', ' ', (string) $method))],
                };

                $rows[] = $this->createJournalRow(
                    $run,
                    $actorId,
                    $entryDate,
                    $ref,
                    "run-{$run->id}-cr-payable-{$method}",
                    $acctCode,
                    $acctName,
                    (string) $method,
                    0,
                    $methodNet,
                    $groupItems->count() . ' employee(s) queued via ' . strtoupper(str_replace('_', ' ', (string) $method))
                );
            }

            $totalDebit = round(collect($rows)->sum('debit'), 2);
            $totalCredit = round(collect($rows)->sum('credit'), 2);
            if (abs($totalDebit - $totalCredit) >= 0.01) {
                throw new RuntimeException("Journal out of balance (DR {$totalDebit} vs CR {$totalCredit}).");
            }

            $run->update([
                'status' => 'journaled',
                'journal_posted_at' => now(),
                'journal_idempotency_key' => "payroll-journal-run-{$run->id}",
            ]);

            return collect($rows);
        });

        return [
            'already_posted' => false,
            'entries' => $entries,
        ];
    }

    private function createJournalRow(
        PayrollRun $run,
        int $actorId,
        string $entryDate,
        string $reference,
        string $idempotencyKey,
        string $accountCode,
        string $accountName,
        ?string $paymentMethod,
        float $debit,
        float $credit,
        string $memo
    ): PayrollJournalEntry {
        return PayrollJournalEntry::firstOrCreate(
            ['idempotency_key' => $idempotencyKey],
            [
                'tenant_id' => $run->tenant_id,
                'payroll_run_id' => $run->id,
                'entry_date' => $entryDate,
                'reference' => $reference,
                'account_code' => $accountCode,
                'account_name' => $accountName,
                'payment_method' => $paymentMethod,
                'debit' => round($debit, 2),
                'credit' => round($credit, 2),
                'memo' => $memo,
                'created_by' => $actorId,
            ]
        );
    }
}
