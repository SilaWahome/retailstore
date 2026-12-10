@extends('layouts.app')

@section('title', 'My Payslips & Year-to-Date Totals')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">My Payslips &amp; YTD Tax Summary</h1>
        <p style="color: var(--text-muted); font-size: 0.88rem; margin-top: 0.25rem;">
            Self-service access to your approved pay stubs and year-to-date withholdings.
        </p>
    </div>
</div>

<div class="grid-2" style="grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 1rem; margin-bottom: 1.5rem;">
    <div class="glass-panel panel-body">
        <div style="font-size: 0.78rem; color: var(--text-muted);">YTD Gross Earnings</div>
        <div style="font-size: 1.25rem; font-weight: 800;">{{ number_format($ytdGross, 2) }}</div>
        <div style="font-size: 0.72rem; color: var(--text-muted); margin-top: 0.25rem;">Total salary, overtime, commissions &amp; bonuses earned from Jan 1 before deductions.</div>
    </div>
    <div class="glass-panel panel-body">
        <div style="font-size: 0.78rem; color: var(--text-muted);">YTD Income Tax Withheld</div>
        <div style="font-size: 1.25rem; font-weight: 800; color: #ef4444;">{{ number_format($ytdTax, 2) }}</div>
        <div style="font-size: 0.72rem; color: var(--text-muted); margin-top: 0.25rem;">Cumulative PAYE income tax withheld across your approved pay stubs this year.</div>
    </div>
    <div class="glass-panel panel-body">
        <div style="font-size: 0.78rem; color: var(--text-muted);">YTD Net Pay</div>
        <div style="font-size: 1.25rem; font-weight: 800; color: #10b981;">{{ number_format($ytdNet, 2) }}</div>
        <div style="font-size: 0.72rem; color: var(--text-muted); margin-top: 0.25rem;">Total take-home pay after taxes and deductions across this year's runs.</div>
    </div>
</div>

<div class="glass-panel" style="overflow: hidden;">
    <div class="custom-table-container" style="overflow-x: auto;">
        <table class="custom-table">
            <thead>
                <tr>
                    <th>Run #</th>
                    <th>Period</th>
                    <th>Pay Date</th>
                    <th>Payment Method</th>
                    <th>Gross Pay</th>
                    <th>Deductions</th>
                    <th>Net Pay</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($payslips as $ps)
                    <tr>
                        <td style="font-weight: 700;">{{ $ps->payrollRun?->run_number }}</td>
                        <td>{{ $ps->payrollRun?->period_start?->format('Y-m-d') }} &rarr; {{ $ps->payrollRun?->period_end?->format('Y-m-d') }}</td>
                        <td>{{ $ps->payrollRun?->pay_date?->format('Y-m-d') }}</td>
                        <td>{{ strtoupper(str_replace('_', ' ', $ps->payment_method)) }}</td>
                        <td>{{ $ps->payrollRun?->currency_code }} {{ number_format($ps->gross_pay, 2) }}</td>
                        <td>{{ $ps->payrollRun?->currency_code }} {{ number_format($ps->total_deductions, 2) }}</td>
                        <td style="font-weight: 700; color: #10b981;">{{ $ps->payrollRun?->currency_code }} {{ number_format($ps->net_pay, 2) }}</td>
                        <td>
                            <a href="{{ route('payroll.payslip.show', $ps) }}" class="btn-secondary" style="text-decoration: none; font-size: 0.78rem; padding: 0.35rem 0.7rem;">
                                View Pay Stub
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" style="text-align: center; color: var(--text-muted); padding: 2rem;">
                            <div>No approved personal payslips available for your user account yet.</div>
                            @if(!empty($canViewPayrollConsole))
                                <div style="font-size: 0.8rem; margin-top: 0.5rem;">
                                    This page shows only <strong>your own</strong> pay stubs. To view or print staff pay stubs (or add a Payroll Profile for yourself), open
                                    <a href="{{ route('payroll.index') }}" style="color: var(--primary); font-weight: 700; text-decoration: underline;">Payroll &rarr; Payroll Runs History</a>.
                                </div>
                            @endif
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
