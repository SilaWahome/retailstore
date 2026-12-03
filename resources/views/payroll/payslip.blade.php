@extends('layouts.app')

@section('title', 'Pay Stub - ' . $item->employee_name)

@section('content')
@php
    $run = $item->payrollRun;
    $currency = $run?->currency_code ?? 'UGX';
    $snapshot = $run?->policy_snapshot ?? [];
    $countryCode = strtoupper((string) ($run?->country_code ?? $snapshot['country_code'] ?? 'UG'));
    $isKenya = $countryCode === 'KE';
    $jurisdiction = \App\Support\PayrollJurisdiction::get($countryCode);
    $taxMode = $snapshot['tax_calculation_mode'] ?? 'statutory';
    $attInfo = $item->statutory_breakdown['attendance'] ?? ['attendances_count' => 0, 'off_days_count' => 0];
    $preTaxStatTotal = $isKenya
        ? round(($item->housing_levy_employee ?? 0) + ($item->social_security_employee ?? 0) + ($item->shif_deduction ?? 0), 2)
        : 0.0;
    $totalPreTax = round($preTaxStatTotal + $item->pretax_deductions, 2);
    $totalPostTax = round(($isKenya ? 0.0 : $item->social_security_employee) + $item->posttax_deductions, 2);
    $employeeDedSummary = round($totalPreTax + $totalPostTax, 2);
@endphp
<div class="page-header">
    <div>
        <h1 class="page-title">Itemized Pay Stub — {{ $item->employee_name }}</h1>
        <p style="color: var(--text-muted); font-size: 0.88rem; margin-top: 0.25rem;">
            {{ $run?->tenant?->name ?? 'Store' }} ({{ $jurisdiction['name'] }}) &bull; Run {{ $run?->run_number }} &bull; Pay Date {{ $run?->pay_date?->format('Y-m-d') }}
        </p>
    </div>
    <button type="button" onclick="window.print()" class="btn-secondary" style="cursor: pointer;">Print Pay Stub</button>
</div>

<div class="glass-panel" style="max-width: 820px; margin: 0 auto 3rem auto; padding: 2rem;">
    <div style="display: flex; justify-content: space-between; flex-wrap: wrap; gap: 1rem; border-bottom: 1px solid var(--card-border); padding-bottom: 1rem; margin-bottom: 1.25rem;">
        <div>
            <div style="font-size: 0.78rem; color: var(--text-muted);">Employee</div>
            <strong style="font-size: 1.05rem;">{{ $item->employee_name }}</strong>
            <div style="font-size: 0.82rem; color: var(--text-muted);">{{ strtoupper($item->employee_role) }} &bull; {{ strtoupper($item->pay_type) }} &bull; Reg: {{ $item->user?->created_at?->format('M d, Y') ?? '-' }}</div>
        </div>
        <div>
            <div style="font-size: 0.78rem; color: var(--text-muted);">Payment Channel (Journal Queue)</div>
            <strong>{{ strtoupper(str_replace('_', ' ', $item->payment_method)) }}</strong>
            <div style="font-size: 0.82rem; color: var(--text-muted);">{{ $item->payment_destination ?: 'N/A' }}</div>
        </div>
        <div>
            <div style="font-size: 0.78rem; color: var(--text-muted);">Pay Period</div>
            <strong>{{ $run?->period_start?->format('Y-m-d') }} &rarr; {{ $run?->period_end?->format('Y-m-d') }}</strong>
            <div style="font-size: 0.82rem; color: var(--text-muted);">Status: {{ strtoupper($run?->status ?? 'DRAFT') }}</div>
        </div>
    </div>

    <div class="grid-2" style="gap: 1.5rem; margin-bottom: 1.5rem;">
        {{-- 1. Earnings & Earnings Adjustments --}}
        <div>
            <h3 style="font-size: 0.95rem; font-weight: 700; margin-bottom: 0.55rem;">Earnings</h3>
            <div class="p-and-l-row"><span>Basic Pay ({{ $item->hours_worked }} hrs)</span><strong>{{ $currency }} {{ number_format($item->base_pay, 2) }}</strong></div>
            <div class="p-and-l-row"><span>Overtime ({{ $item->overtime_hours }} hrs)</span><strong>{{ $currency }} {{ number_format($item->overtime_pay, 2) }}</strong></div>
            <div class="p-and-l-row"><span>Taxable Allowances</span><strong>{{ $currency }} {{ number_format($item->taxable_allowances ?? 0, 2) }}</strong></div>
            <div class="p-and-l-row"><span>Non-Taxable Allowances &amp; Reimb.</span><strong>{{ $currency }} {{ number_format(($item->non_taxable_allowances ?? 0) + $item->reimbursements, 2) }}</strong></div>
            <div class="p-and-l-row"><span>Commissions &amp; Bonuses</span><strong>{{ $currency }} {{ number_format($item->commission_pay + $item->bonuses, 2) }}</strong></div>
            <div class="p-and-l-row"><span>Retro Adjustment</span><strong>{{ $currency }} {{ number_format($item->retro_adjustment, 2) }}</strong></div>
            <div class="p-and-l-row" style="border-top: 2px solid var(--card-border); margin-top: 0.4rem; padding-top: 0.5rem;">
                <strong>GROSS EARNINGS</strong>
                <strong>{{ $currency }} {{ number_format($item->gross_pay, 2) }}</strong>
            </div>

            <h3 style="font-size: 0.92rem; font-weight: 700; margin: 1.1rem 0 0.5rem 0;">Earnings Adjustments</h3>
            <div class="p-and-l-row"><span>Absenteeism</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->absenteeism_deduction ?? 0, 2) }}</strong></div>
            <div class="p-and-l-row"><span>Attendance Irregularities</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->attendance_irregularity_deduction ?? 0, 2) }}</strong></div>
            <div class="p-and-l-row"><span>Early Checkout</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->early_checkout_deduction ?? 0, 2) }}</strong></div>
            <div class="p-and-l-row"><span>Lateness ({{ $item->late_days }}d)</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->late_penalty, 2) }}</strong></div>
            <div class="p-and-l-row"><span>Unpaid Leave ({{ $item->unpaid_leave_days }}d)</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->unpaid_leave_deduction, 2) }}</strong></div>
            <div class="p-and-l-row"><span>Task Penalties</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->task_penalties ?? 0, 2) }}</strong></div>
            <div class="p-and-l-row" style="border-top: 1px solid var(--card-border); margin-top: 0.35rem; padding-top: 0.4rem;">
                <strong>Total Earnings Adjustments</strong>
                <strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->total_earnings_adjustments ?? 0, 2) }}</strong>
            </div>
        </div>

        {{-- 2. Pre-Tax Statutory, Tax Calculation, Post-Tax & Deduction Summary --}}
        <div>
            <h3 style="font-size: 0.95rem; font-weight: 700; margin-bottom: 0.55rem;">Pre-Tax &amp; Statutory Deductions</h3>
            @if($isKenya)
                <div class="p-and-l-row"><span>NSSF Tier I</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->nssf_tier1 ?? 0, 2) }}</strong></div>
                <div class="p-and-l-row"><span>NSSF Tier II</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->nssf_tier2 ?? 0, 2) }}</strong></div>
                <div class="p-and-l-row"><span>SHIF</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->shif_deduction ?? 0, 2) }}</strong></div>
                <div class="p-and-l-row"><span>Housing Levy (1.5%)</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->housing_levy_employee ?? 0, 2) }}</strong></div>
            @endif
            <div class="p-and-l-row"><span>Voluntary Pre-Tax Deductions</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->pretax_deductions, 2) }}</strong></div>
            <div class="p-and-l-row" style="border-top: 1px solid var(--card-border); margin-top: 0.35rem; padding-top: 0.4rem;">
                <strong>Taxable Income</strong>
                <strong>{{ $currency }} {{ number_format($item->taxable_income, 2) }}</strong>
            </div>

            <h3 style="font-size: 0.92rem; font-weight: 700; margin: 1rem 0 0.45rem 0;">Tax Calculation ({{ $jurisdiction['tax_authority'] }})</h3>
            <div class="p-and-l-row"><span>Gross Tax</span><strong>{{ $currency }} {{ number_format($item->gross_tax ?? $item->income_tax, 2) }}</strong></div>
            <div class="p-and-l-row"><span>Tax Relief</span><strong style="color: #10b981;">-{{ $currency }} {{ number_format($item->tax_relief ?? 0, 2) }}</strong></div>
            <div class="p-and-l-row"><span>Tax Payable (PAYE)</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->income_tax, 2) }}</strong></div>

            <h3 style="font-size: 0.92rem; font-weight: 700; margin: 1rem 0 0.45rem 0;">Post-Tax &amp; Deduction Summary</h3>
            @if(!$isKenya)
                <div class="p-and-l-row"><span>NSSF Employee ({{ number_format($snapshot['social_security_employee_percent'] ?? 5, 1) }}%)</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->social_security_employee, 2) }}</strong></div>
            @endif
            <div class="p-and-l-row"><span>Post-Tax / Loan Deductions</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->posttax_deductions, 2) }}</strong></div>
            <div class="p-and-l-row"><span>Salary Advances</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->salary_advances ?? 0, 2) }}</strong></div>
            <div class="p-and-l-row"><span>Employee Deductions Summary</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($employeeDedSummary, 2) }}</strong></div>
            <div class="p-and-l-row" style="border-top: 2px solid var(--card-border); margin-top: 0.4rem; padding-top: 0.5rem;">
                <strong>TOTAL DEDUCTIONS</strong>
                <strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->total_deductions, 2) }}</strong>
            </div>
        </div>
    </div>

    <div style="display: flex; justify-content: space-between; align-items: center; padding: 1rem 1.25rem; border-radius: 10px; background: rgba(16, 185, 129, 0.1); border: 1px solid rgba(16, 185, 129, 0.3); flex-wrap: wrap; gap: 0.75rem;">
        <div>
            <div style="font-size: 0.8rem; color: var(--text-muted);">NET PAY</div>
            <div style="font-size: 1.5rem; font-weight: 800; color: #10b981;">{{ $currency }} {{ number_format($item->net_pay, 2) }}</div>
        </div>
        <div style="font-size: 0.8rem; color: var(--text-muted);">
            <div><strong>Attendance Information</strong></div>
            <div>Attendances Logged: <strong>{{ (int) ($attInfo['attendances_count'] ?? 0) }}</strong> &bull; Off Days (Sunday): <strong>{{ (int) ($attInfo['off_days_count'] ?? 0) }}</strong></div>
        </div>
        <div style="text-align: right; font-size: 0.8rem; color: var(--text-muted);">
            <div>YTD Gross: <strong>{{ $currency }} {{ number_format($item->ytd_gross, 2) }}</strong></div>
            <div>YTD Tax: <strong>{{ $currency }} {{ number_format($item->ytd_tax, 2) }}</strong></div>
            <div>YTD Net: <strong>{{ $currency }} {{ number_format($item->ytd_net, 2) }}</strong></div>
        </div>
    </div>

    <div style="margin-top: 1.5rem; padding-top: 1.25rem; border-top: 1px solid var(--card-border);">
        <h3 style="font-size: 0.95rem; font-weight: 700; margin-bottom: 0.65rem;">Understanding Your Payslip</h3>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 0.75rem; font-size: 0.8rem; color: var(--text-muted); line-height: 1.45;">
            <div><strong style="color: var(--text-main);">Gross Earnings:</strong> Total earnings before deductions (Basic Pay + Overtime + Allowances + Commissions + Bonuses + Reimbursements).</div>
            <div><strong style="color: var(--text-main);">Earnings Adjustments:</strong> Penalties for Absenteeism, Lateness, Early Checkout, Unpaid Leave, or Task Penalties applied before tax.</div>
            @if($isKenya)
                <div><strong style="color: var(--text-main);">NSSF Tier I &amp; II / SHIF / Housing Levy:</strong> Statutory Kenya pre-tax deductions (NSSF 6% Tier I &amp; II, SHIF 2.75%, Affordable Housing Levy 1.5%) deducted before PAYE tax calculation.</div>
                <div><strong style="color: var(--text-main);">KRA PAYE &amp; Tax Relief:</strong> Progressive monthly tax bands minus Personal Relief ({{ $currency }} {{ number_format($snapshot['personal_relief_amount'] ?? 2400, 0) }}) on runs calculated under {{ $jurisdiction['tax_authority'] }} {{ strtoupper($taxMode) }} mode.</div>
            @else
                <div><strong style="color: var(--text-main);">URA PAYE &amp; NSSF ({{ $jurisdiction['name'] }}):</strong> Progressive {{ $jurisdiction['tax_authority'] }} monthly PAYE tax plus Employee NSSF ({{ number_format($snapshot['social_security_employee_percent'] ?? 5, 1) }}%) under {{ strtoupper($taxMode) }} mode.</div>
            @endif
            <div><strong style="color: var(--text-main);">Post-Tax &amp; Salary Advances:</strong> Loans and salary advances deducted after statutory tax calculation.</div>
            <div><strong style="color: var(--text-main);">Net Pay &amp; YTD:</strong> Final take-home amount (Gross Earnings &minus; Total Deductions) plus cumulative Year-to-Date totals from January 1.</div>
        </div>
    </div>
</div>
@endsection
