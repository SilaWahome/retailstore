@extends('layouts.app')

@section('title', 'Pay Stub - ' . $item->employee_name)

@section('content')
@php
    $run = $item->payrollRun;
    $currency = $run?->currency_code ?? 'UGX';
@endphp
<div class="page-header">
    <div>
        <h1 class="page-title">Itemized Pay Stub — {{ $item->employee_name }}</h1>
        <p style="color: var(--text-muted); font-size: 0.88rem; margin-top: 0.25rem;">
            {{ $run?->tenant?->name ?? 'Store' }} &bull; Run {{ $run?->run_number }} &bull; Pay Date {{ $run?->pay_date?->format('Y-m-d') }}
        </p>
    </div>
    <button type="button" onclick="window.print()" class="btn-secondary" style="cursor: pointer;">Print Pay Stub</button>
</div>

<div class="glass-panel" style="max-width: 760px; margin: 0 auto 3rem auto; padding: 2rem;">
    <div style="display: flex; justify-content: space-between; flex-wrap: wrap; gap: 1rem; border-bottom: 1px solid var(--card-border); padding-bottom: 1rem; margin-bottom: 1.25rem;">
        <div>
            <div style="font-size: 0.78rem; color: var(--text-muted);">Employee</div>
            <strong style="font-size: 1.05rem;">{{ $item->employee_name }}</strong>
            <div style="font-size: 0.82rem; color: var(--text-muted);">{{ strtoupper($item->employee_role) }} &bull; {{ strtoupper($item->pay_type) }}</div>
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
        <div>
            <h3 style="font-size: 0.95rem; font-weight: 700; margin-bottom: 0.6rem;">Earnings</h3>
            <div class="p-and-l-row"><span>Base Pay ({{ $item->hours_worked }} hrs)</span><strong>{{ $currency }} {{ number_format($item->base_pay, 2) }}</strong></div>
            <div class="p-and-l-row"><span>Overtime ({{ $item->overtime_hours }} hrs)</span><strong>{{ $currency }} {{ number_format($item->overtime_pay, 2) }}</strong></div>
            <div class="p-and-l-row"><span>Commissions</span><strong>{{ $currency }} {{ number_format($item->commission_pay, 2) }}</strong></div>
            <div class="p-and-l-row"><span>Bonuses</span><strong>{{ $currency }} {{ number_format($item->bonuses, 2) }}</strong></div>
            <div class="p-and-l-row"><span>Reimbursements (Non-Taxable)</span><strong>{{ $currency }} {{ number_format($item->reimbursements, 2) }}</strong></div>
            <div class="p-and-l-row"><span>Retro Adjustment</span><strong>{{ $currency }} {{ number_format($item->retro_adjustment, 2) }}</strong></div>
            @if($item->unpaid_leave_deduction > 0)
                <div class="p-and-l-row"><span>Less: Unpaid Leave ({{ $item->unpaid_leave_days }}d)</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->unpaid_leave_deduction, 2) }}</strong></div>
            @endif
            <div class="p-and-l-row" style="border-top: 2px solid var(--card-border); margin-top: 0.4rem; padding-top: 0.5rem;">
                <strong>GROSS PAY</strong>
                <strong>{{ $currency }} {{ number_format($item->gross_pay, 2) }}</strong>
            </div>
        </div>

        <div>
            <h3 style="font-size: 0.95rem; font-weight: 700; margin-bottom: 0.6rem;">Deductions &amp; Taxes</h3>
            <div class="p-and-l-row"><span>Income Tax (PAYE)</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->income_tax, 2) }}</strong></div>
            <div class="p-and-l-row"><span>Employee Social Security</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->social_security_employee, 2) }}</strong></div>
            <div class="p-and-l-row"><span>Pre-Tax Deductions</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->pretax_deductions, 2) }}</strong></div>
            <div class="p-and-l-row"><span>Post-Tax / Loan Deductions</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->posttax_deductions, 2) }}</strong></div>
            <div class="p-and-l-row"><span>Late Penalties ({{ $item->late_days }}d)</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->late_penalty, 2) }}</strong></div>
            <div class="p-and-l-row" style="border-top: 2px solid var(--card-border); margin-top: 0.4rem; padding-top: 0.5rem;">
                <strong>TOTAL DEDUCTIONS</strong>
                <strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->total_deductions, 2) }}</strong>
            </div>
        </div>
    </div>

    <div style="display: flex; justify-content: space-between; align-items: center; padding: 1rem 1.25rem; border-radius: 10px; background: rgba(16, 185, 129, 0.1); border: 1px solid rgba(16, 185, 129, 0.3);">
        <div>
            <div style="font-size: 0.8rem; color: var(--text-muted);">NET PAY</div>
            <div style="font-size: 1.5rem; font-weight: 800; color: #10b981;">{{ $currency }} {{ number_format($item->net_pay, 2) }}</div>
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
            <div><strong style="color: var(--text-main);">Gross Pay:</strong> Total earnings before deductions (Base Pay + Overtime + Commissions + Bonuses + Retro Adjustments, minus Unpaid Leave).</div>
            <div><strong style="color: var(--text-main);">Income Tax (PAYE):</strong> Statutory tax withheld on taxable income above your tax-exempt band (Rate on this run: {{ number_format($run?->policy_snapshot['tax_rate_percent'] ?? 0, 2) }}%).</div>
            <div><strong style="color: var(--text-main);">Employee Social Security:</strong> Statutory pension/social contribution deducted from your pay ({{ number_format($run?->policy_snapshot['social_security_employee_percent'] ?? 0, 2) }}%).</div>
            <div><strong style="color: var(--text-main);">Pre-Tax vs Post-Tax Deductions:</strong> Pre-tax items (e.g. pension/benefits) reduce taxable pay before tax; Post-tax items (e.g. staff loans/advances) are deducted after tax.</div>
            <div><strong style="color: var(--text-main);">Reimbursements (Non-Taxable):</strong> Business expenses you paid out of pocket (e.g. transport/airtime) refunded back to you tax-free.</div>
            <div><strong style="color: var(--text-main);">Retro Adjustment:</strong> Positive or negative correction carried from an earlier closed payroll period.</div>
            <div><strong style="color: var(--text-main);">Net Pay:</strong> Your final take-home amount (Gross Pay + Reimbursements &minus; Total Deductions).</div>
            <div><strong style="color: var(--text-main);">YTD (Year-to-Date):</strong> Running cumulative total of your Gross Pay, Tax Withheld, and Net Pay from January 1 through this pay date.</div>
        </div>
    </div>
</div>
@endsection
