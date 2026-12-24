<?php

namespace App\Services;

use App\Models\PayrollJournalEntry;
use App\Models\PayrollRun;
use App\Models\PayrollRunItem;
use App\Support\PayrollJurisdiction;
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

        $countryCode = strtoupper((string) ($policy['country_code'] ?? 'UG'));
        $taxMode = (string) ($policy['tax_calculation_mode'] ?? 'statutory');
        $applyPaye = array_key_exists('apply_paye', $policy) ? (bool) $policy['apply_paye'] : true;
        $applyNssf = array_key_exists('apply_nssf', $policy) ? (bool) $policy['apply_nssf'] : true;
        $applyShif = $countryCode === 'KE' && (array_key_exists('apply_shif', $policy) ? (bool) $policy['apply_shif'] : true);
        $applyHousingLevy = $countryCode === 'KE' && (array_key_exists('apply_housing_levy', $policy) ? (bool) $policy['apply_housing_levy'] : true);

        $stdHours = max(1.0, (float) ($policy['standard_monthly_hours'] ?? 160));
        $otMult = (float) ($policy['overtime_multiplier'] ?? 1.5);
        $latePenaltyUnit = (float) ($policy['late_penalty_amount'] ?? 0);
        $taxPct = (float) ($policy['tax_rate_percent'] ?? 0);
        $taxExempt = (float) ($policy['tax_exempt_threshold'] ?? 0);
        $personalReliefCfg = (float) ($policy['personal_relief_amount'] ?? ($countryCode === 'KE' ? 2400.0 : 0.0));
        $empSsPct = (float) ($policy['social_security_employee_percent'] ?? ($countryCode === 'KE' ? 6.0 : 5.0));
        $employerSsPct = (float) ($policy['social_security_employer_percent'] ?? ($countryCode === 'KE' ? 6.0 : 10.0));
        $nssfTier1Limit = (float) ($policy['nssf_tier1_limit'] ?? 9000.0);
        $nssfTier2Limit = (float) ($policy['nssf_tier2_limit'] ?? 108000.0);
        $nssfRatePct = (float) ($policy['nssf_rate_percent'] ?? 6.0);
        $shifRatePct = (float) ($policy['shif_rate_percent'] ?? 2.75);
        $shifMinAmt = (float) ($policy['shif_min_amount'] ?? 300.0);
        $ahlRatePct = (float) ($policy['housing_levy_percent'] ?? 1.50);
        $spikePct = (float) ($policy['anomaly_spike_percent'] ?? 25);

        $hoursWorked = (float) $item->hours_worked;
        $overtimeHours = (float) $item->overtime_hours;
        $lateDays = (int) $item->late_days;
        $unpaidLeaveDays = (float) $item->unpaid_leave_days;
        $salesVolume = (float) $item->sales_volume;
        $bonuses = (float) $item->bonuses;
        $taxableAllowances = (float) ($item->taxable_allowances ?? 0);
        $nonTaxableAllowances = (float) ($item->non_taxable_allowances ?? 0);
        $reimbursements = (float) $item->reimbursements;
        $retroAdj = (float) $item->retro_adjustment;

        $absenteeismDed = round(max(0.0, (float) ($item->absenteeism_deduction ?? 0)), 2);
        $attIrregDed = round(max(0.0, (float) ($item->attendance_irregularity_deduction ?? 0)), 2);
        $earlyCheckoutDed = round(max(0.0, (float) ($item->early_checkout_deduction ?? 0)), 2);
        $taskPenalties = round(max(0.0, (float) ($item->task_penalties ?? 0)), 2);

        $pretax = round(max(0.0, (float) $item->pretax_deductions), 2);
        $posttax = round(max(0.0, (float) $item->posttax_deductions), 2);
        $salaryAdvances = round(max(0.0, (float) ($item->salary_advances ?? 0)), 2);

        // 1. Earnings
        $basePay = match ($payType) {
            'hourly' => round($hoursWorked * $hourlyRate, 2),
            'commission' => 0.0,
            'hybrid', 'salaried' => round($baseSalary, 2),
            default => round($baseSalary, 2),
        };

        $effectiveHourly = $hourlyRate > 0 ? $hourlyRate : ($baseSalary > 0 ? $baseSalary / $stdHours : 0);
        $overtimePay = round($overtimeHours * $effectiveHourly * $otMult, 2);

        $minCommissionSales = array_key_exists('min_commission_sales', $policy)
            ? max(0.0, (float) $policy['min_commission_sales'])
            : \App\Models\Tenant::DEFAULT_MIN_COMMISSION_SALES;

        $commissionPay = (in_array($payType, ['commission', 'hybrid'], true) && $salesVolume >= $minCommissionSales)
            ? round($salesVolume * ($commPct / 100), 2)
            : 0.0;

        $grossPay = round(
            $basePay + $overtimePay + $commissionPay + $bonuses + $taxableAllowances + $nonTaxableAllowances + $reimbursements + $retroAdj,
            2
        );

        // Taxable portion excludes non-taxable allowances and expense reimbursements
        $taxableGrossPool = max(
            0.0,
            $basePay + $overtimePay + $commissionPay + $bonuses + $taxableAllowances + $retroAdj
        );

        // 2. Earnings Adjustments
        $dailyRate = $baseSalary > 0 ? ($baseSalary / 22.0) : ($effectiveHourly * 8.0);
        $unpaidLeaveDed = round(max(0.0, $unpaidLeaveDays) * $dailyRate, 2);
        $latePenalty = round(max(0, $lateDays) * $latePenaltyUnit, 2);

        $totalEarningsAdjustments = round(
            $unpaidLeaveDed + $absenteeismDed + $attIrregDed + $earlyCheckoutDed + $latePenalty + $taskPenalties,
            2
        );

        $adjustedGross = round(max(0.0, $taxableGrossPool - $totalEarningsAdjustments), 2);

        // 3. Statutory Pre-Tax / Social Security Deductions (Country-Aware)
        $nssfTier1 = 0.0;
        $nssfTier2 = 0.0;
        $ssEmployee = 0.0;
        $ssEmployer = 0.0;
        $shif = 0.0;
        $housingLevyEmp = 0.0;
        $housingLevyEmpr = 0.0;

        if ($countryCode === 'KE') {
            if ($applyNssf && $adjustedGross > 0) {
                if ($taxMode === 'statutory' || $nssfTier1Limit > 0) {
                    $nssfCalc = PayrollJurisdiction::calculateKenyaNssf(
                        $adjustedGross,
                        $nssfTier1Limit,
                        $nssfTier2Limit,
                        $nssfRatePct
                    );
                    $nssfTier1 = $nssfCalc['tier1'];
                    $nssfTier2 = $nssfCalc['tier2'];
                    $ssEmployee = $nssfCalc['total'];
                    $ssEmployer = $nssfCalc['total'];
                } else {
                    $ssEmployee = round($adjustedGross * ($empSsPct / 100), 2);
                    $ssEmployer = round($adjustedGross * ($employerSsPct / 100), 2);
                }
            }

            if ($applyShif && $adjustedGross > 0) {
                $shif = round(max($shifMinAmt, $adjustedGross * ($shifRatePct / 100)), 2);
            }

            if ($applyHousingLevy && $adjustedGross > 0) {
                $housingLevyEmp = round($adjustedGross * ($ahlRatePct / 100), 2);
                $housingLevyEmpr = $housingLevyEmp;
            }

            // Under Kenya statutory rules, NSSF Tier I & II, SHIF, and Affordable Housing Levy are allowable pre-tax deductions
            $taxableIncome = round(max(0.0, $adjustedGross - $ssEmployee - $shif - $housingLevyEmp - $pretax), 2);
        } elseif ($countryCode === 'UG') {
            if ($applyNssf && $adjustedGross > 0) {
                $ssEmployee = round($adjustedGross * ($empSsPct / 100), 2);
                $ssEmployer = round($adjustedGross * ($employerSsPct / 100), 2);
            }

            // Under URA statutory PAYE, employee NSSF 5% does not reduce taxable pay; custom flat mode retains pre-tax SS behavior
            if ($taxMode === 'statutory') {
                $taxableIncome = round(max(0.0, $adjustedGross - $pretax), 2);
            } else {
                $taxableIncome = round(max(0.0, $adjustedGross - $pretax - $ssEmployee), 2);
            }
        } else {
            if ($applyNssf && $adjustedGross > 0) {
                $ssEmployee = round($adjustedGross * ($empSsPct / 100), 2);
                $ssEmployer = round($adjustedGross * ($employerSsPct / 100), 2);
            }

            $taxableIncome = round(max(0.0, $adjustedGross - $pretax - $ssEmployee), 2);
        }

        // 4. Tax Calculation (Gross Tax -> Tax Relief -> Tax Payable)
        $grossTax = 0.0;
        $taxRelief = 0.0;
        $incomeTax = 0.0;

        if ($applyPaye && $taxableIncome > 0) {
            if ($taxMode === 'statutory' && $countryCode === 'KE') {
                $paye = PayrollJurisdiction::calculateKenyaPaye($taxableIncome, $personalReliefCfg);
                $grossTax = $paye['gross_tax'];
                $taxRelief = $paye['tax_relief'];
                $incomeTax = $paye['tax_payable'];
            } elseif ($taxMode === 'statutory' && $countryCode === 'UG') {
                $paye = PayrollJurisdiction::calculateUgandaPaye($taxableIncome);
                $grossTax = $paye['gross_tax'];
                $taxRelief = $paye['tax_relief'];
                $incomeTax = $paye['tax_payable'];
            } else {
                $taxableAboveThreshold = max(0.0, $taxableIncome - $taxExempt);
                $grossTax = round($taxableAboveThreshold * ($taxPct / 100), 2);
                $taxRelief = $grossTax > 0 ? round(min($grossTax, max(0.0, $personalReliefCfg)), 2) : 0.0;
                $incomeTax = round(max(0.0, $grossTax - $taxRelief), 2);
            }
        }

        // 5. Deduction Summary & Net Pay
        $totalDeductions = round(
            $totalEarningsAdjustments
            + $ssEmployee
            + $shif
            + $housingLevyEmp
            + $pretax
            + $incomeTax
            + $posttax
            + $salaryAdvances,
            2
        );
        $netPay = round($grossPay - $totalDeductions, 2);

        // 6. Preserve Attendance Info & Build Structured Breakdown
        $existingBreakdown = is_array($item->statutory_breakdown) ? $item->statutory_breakdown : [];
        $attendanceMeta = $existingBreakdown['attendance'] ?? ['attendances_count' => 0, 'off_days_count' => 0];

        $breakdown = [
            'country_code' => $countryCode,
            'tax_calculation_mode' => $taxMode,
            'adjusted_gross' => $adjustedGross,
            'allowances_total' => round($taxableAllowances + $nonTaxableAllowances, 2),
            'pretax_statutory_total' => $countryCode === 'KE'
                ? round($ssEmployee + $shif + $housingLevyEmp, 2)
                : 0.0,
            'posttax_statutory_total' => $countryCode === 'UG'
                ? $ssEmployee
                : 0.0,
            'attendance' => $attendanceMeta,
        ];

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
            'taxable_allowances' => round($taxableAllowances, 2),
            'non_taxable_allowances' => round($nonTaxableAllowances, 2),
            'gross_pay' => $grossPay,
            'absenteeism_deduction' => $absenteeismDed,
            'attendance_irregularity_deduction' => $attIrregDed,
            'early_checkout_deduction' => $earlyCheckoutDed,
            'late_penalty' => $latePenalty,
            'unpaid_leave_deduction' => $unpaidLeaveDed,
            'task_penalties' => $taskPenalties,
            'total_earnings_adjustments' => $totalEarningsAdjustments,
            'taxable_income' => $taxableIncome,
            'gross_tax' => $grossTax,
            'tax_relief' => $taxRelief,
            'income_tax' => $incomeTax,
            'social_security_employee' => $ssEmployee,
            'social_security_employer' => $ssEmployer,
            'nssf_tier1' => $nssfTier1,
            'nssf_tier2' => $nssfTier2,
            'shif_deduction' => $shif,
            'housing_levy_employee' => $housingLevyEmp,
            'housing_levy_employer' => $housingLevyEmpr,
            'salary_advances' => $salaryAdvances,
            'total_deductions' => $totalDeductions,
            'net_pay' => $netPay,
            'ytd_gross' => round(((float) ($ytdPrior['gross'] ?? 0)) + $grossPay, 2),
            'ytd_tax' => round(((float) ($ytdPrior['tax'] ?? 0)) + $incomeTax, 2),
            'ytd_net' => round(((float) ($ytdPrior['net'] ?? 0)) + $netPay, 2),
            'anomaly_flags' => $anomalies,
            'statutory_breakdown' => $breakdown,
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
            'total_shif' => round((float) $items->sum('shif_deduction'), 2),
            'total_housing_levy_employee' => round((float) $items->sum('housing_levy_employee'), 2),
            'total_housing_levy_employer' => round((float) $items->sum('housing_levy_employer'), 2),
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
            $totalAdjustments = round((float) $run->items->sum('total_earnings_adjustments'), 2);
            $netPayrollExpense = round(max(0.0, $totalGross - $totalAdjustments), 2);

            $totalEmployerSs = round((float) $run->items->sum('social_security_employer'), 2);
            $totalEmpSs = round((float) $run->items->sum('social_security_employee'), 2);
            $totalShif = round((float) $run->items->sum('shif_deduction'), 2);
            $totalEmpAhl = round((float) $run->items->sum('housing_levy_employee'), 2);
            $totalEmployerAhl = round((float) $run->items->sum('housing_levy_employer'), 2);
            $totalTax = round((float) $run->items->sum('income_tax'), 2);
            $totalNet = round((float) $run->items->sum('net_pay'), 2);

            $totalOtherDed = round(
                $netPayrollExpense - $totalTax - $totalEmpSs - $totalShif - $totalEmpAhl - $totalNet,
                2
            );

            $rows = [];

            if ($netPayrollExpense > 0) {
                $rows[] = $this->createJournalRow($run, $actorId, $entryDate, $ref, "run-{$run->id}-dr-salaries", '5100', 'Salaries, Wages & Commissions Expense', null, $netPayrollExpense, 0, "Adjusted gross payroll for {$run->run_number}");
            }

            if ($totalEmployerSs > 0) {
                $rows[] = $this->createJournalRow($run, $actorId, $entryDate, $ref, "run-{$run->id}-dr-employer-ss", '5110', 'Employer NSSF / Social Security Contribution Expense', null, $totalEmployerSs, 0, "Employer NSSF/SS contribution for {$run->run_number}");
            }

            if ($totalEmployerAhl > 0) {
                $rows[] = $this->createJournalRow($run, $actorId, $entryDate, $ref, "run-{$run->id}-dr-employer-ahl", '5115', 'Employer Affordable Housing Levy Expense', null, $totalEmployerAhl, 0, "Employer Housing Levy contribution for {$run->run_number}");
            }

            if ($totalTax > 0) {
                $rows[] = $this->createJournalRow($run, $actorId, $entryDate, $ref, "run-{$run->id}-cr-tax", '2200', 'Income Tax (PAYE) Payable', null, 0, $totalTax, "Statutory income tax withheld ({$run->run_number})");
            }

            $totalSsPayable = round($totalEmpSs + $totalEmployerSs, 2);
            if ($totalSsPayable > 0) {
                $rows[] = $this->createJournalRow($run, $actorId, $entryDate, $ref, "run-{$run->id}-cr-ss", '2210', 'NSSF / Social Security Payable (Employee + Employer)', null, 0, $totalSsPayable, "Combined NSSF/SS liability ({$run->run_number})");
            }

            if ($totalShif > 0) {
                $rows[] = $this->createJournalRow($run, $actorId, $entryDate, $ref, "run-{$run->id}-cr-shif", '2215', 'SHIF / SHA Health Insurance Payable', null, 0, $totalShif, "Statutory SHIF deduction liability ({$run->run_number})");
            }

            $totalAhlPayable = round($totalEmpAhl + $totalEmployerAhl, 2);
            if ($totalAhlPayable > 0) {
                $rows[] = $this->createJournalRow($run, $actorId, $entryDate, $ref, "run-{$run->id}-cr-ahl", '2216', 'Affordable Housing Levy Payable (Employee + Employer)', null, 0, $totalAhlPayable, "Combined Housing Levy liability ({$run->run_number})");
            }

            if ($totalOtherDed > 0) {
                $rows[] = $this->createJournalRow($run, $actorId, $entryDate, $ref, "run-{$run->id}-cr-other-ded", '2220', 'Voluntary Deductions & Salary Advances Payable', null, 0, $totalOtherDed, "Non-tax payroll deductions & advances ({$run->run_number})");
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
