@extends('layouts.app')

@section('title', $user->name . ' - Staff Profile')

@section('content')
<div class="page-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
    <div style="display: flex; align-items: center; gap: 1rem;">
        <div style="width: 54px; height: 54px; border-radius: 50%; background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%); color: #fff; display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 1.35rem;">
            {{ strtoupper(substr($user->name, 0, 1)) }}
        </div>
        <div>
            <h1 class="page-title" style="margin: 0;">{{ $user->name }}</h1>
            <p style="color: var(--text-muted); font-size: 0.88rem; margin-top: 0.15rem;">
                {{ strtoupper($user->role) }} &bull; {{ $user->email }} &bull; {{ $user->branch?->name ?? 'All Branches' }}
            </p>
        </div>
    </div>
    <div style="display: flex; gap: 0.6rem; flex-wrap: wrap;">
        <a href="{{ route('users.index') }}" class="btn-secondary" style="text-decoration: none;">&larr; Staff Directory</a>
        @if(in_array(auth()->user()->role, ['admin', 'manager', 'accountant', 'superadmin'], true))
            <a href="{{ route('payroll.index', ['tab' => 'profiles']) }}" class="btn-primary" style="text-decoration: none;">Payroll &amp; Salary Setup</a>
        @endif
    </div>
</div>

{{-- TOP KPI CARDS --}}
@php
    $pendingAdvTotal = (float) $advances->where('status', 'pending')->sum('amount');
    $presentCount = $attendances->where('status', 'present')->count();
    $lateCount = $attendances->where('status', 'late')->count();
@endphp
<div class="grid-4" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 1rem; margin-bottom: 1.5rem;">
    @if($canViewSalaryDetails ?? false)
    <div class="glass-panel panel-body" style="border-left: 4px solid var(--primary);">
        <p style="font-size: 0.78rem; color: var(--text-muted); margin-bottom: 0.25rem;">Base Salary / Pay Type</p>
        <h3 style="font-size: 1.35rem; font-weight: 800;">
            {{ $profile ? $baseCurrency->symbol . number_format((float) $profile->base_salary, 2) : 'Not Configured' }}
        </h3>
        <span style="font-size: 0.76rem; color: var(--text-muted);">
            {{ $profile ? strtoupper($profile->pay_type) . ' • Comm ' . number_format((float) $profile->commission_rate_percent, 1) . '%' : 'No payroll profile yet' }}
        </span>
    </div>
    @endif

    <div class="glass-panel panel-body" style="border-left: 4px solid var(--accent-emerald);">
        <p style="font-size: 0.78rem; color: var(--text-muted); margin-bottom: 0.25rem;">Tickets &amp; Sales (This Month)</p>
        <h3 style="font-size: 1.35rem; font-weight: 800; color: var(--accent-emerald);">
            {{ $baseCurrency->symbol }}{{ number_format($monthTicketsRevenue, 2) }}
        </h3>
        <span style="font-size: 0.76rem; color: var(--text-muted);">
            {{ $monthTicketsCount }} ticket(s) month &bull; {{ $todayTicketsCount }} today ({{ $baseCurrency->symbol }}{{ number_format($todayTicketsRevenue, 2) }})
        </span>
    </div>

    @if($canViewSalaryDetails ?? false)
    <div class="glass-panel panel-body" style="border-left: 4px solid var(--accent-amber);">
        <p style="font-size: 0.78rem; color: var(--text-muted); margin-bottom: 0.25rem;">Pending Salary Advances</p>
        <h3 style="font-size: 1.35rem; font-weight: 800; color: var(--accent-amber);">
            {{ $baseCurrency->symbol }}{{ number_format($pendingAdvTotal, 2) }}
        </h3>
        <span style="font-size: 0.76rem; color: var(--text-muted);">
            {{ $advances->where('status', 'pending')->count() }} pending recovery
        </span>
    </div>
    @endif

    <div class="glass-panel panel-body" style="border-left: 4px solid #38bdf8;">
        <p style="font-size: 0.78rem; color: var(--text-muted); margin-bottom: 0.25rem;">Entry &amp; Biometric Status</p>
        <h3 style="font-size: 1.35rem; font-weight: 800;">
            {{ $presentCount }} Present / {{ $lateCount }} Late
        </h3>
        <span style="font-size: 0.76rem; color: var(--text-muted);">
            {{ $fingerprintTemplates->count() }} fingerprint(s) enrolled
        </span>
    </div>
</div>

@if($canViewSalaryDetails ?? false)
{{-- SALARY & PAYROLL DETAILS --}}
<div class="grid-2" style="margin-bottom: 1.5rem; align-items: start;">
    <div class="glass-panel">
        <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
            <h2 style="font-size: 1.05rem; font-weight: 700;">Salary Profile &amp; Payout Details</h2>
        </div>
        <div class="panel-body" style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.75rem; font-size: 0.86rem;">
            @if($profile)
                <div><span style="color: var(--text-muted);">Pay Type:</span> <strong>{{ strtoupper($profile->pay_type) }}</strong></div>
                <div><span style="color: var(--text-muted);">Base Salary:</span> <strong>{{ $baseCurrency->symbol }}{{ number_format((float) $profile->base_salary, 2) }}</strong></div>
                <div><span style="color: var(--text-muted);">Hourly Rate:</span> <strong>{{ $baseCurrency->symbol }}{{ number_format((float) $profile->hourly_rate, 2) }}</strong></div>
                <div><span style="color: var(--text-muted);">Commission:</span> <strong>{{ number_format((float) $profile->commission_rate_percent, 1) }}%</strong> (Est. {{ $baseCurrency->symbol }}{{ number_format($monthCommission, 2) }})</div>
                <div><span style="color: var(--text-muted);">Payment Method:</span> <strong>{{ strtoupper(str_replace('_', ' ', $profile->payment_method)) }}</strong></div>
                <div><span style="color: var(--text-muted);">Destination:</span> <strong>{{ $profile->paymentDestinationLabel() ?: '-' }}</strong></div>
                <div><span style="color: var(--text-muted);">TIN / Tax ID:</span> <strong>{{ $profile->tax_id ?: '-' }}</strong></div>
                <div><span style="color: var(--text-muted);">Leave Balance:</span> <strong>{{ number_format((float) $profile->leave_balance_days, 1) }} / {{ number_format((float) $profile->annual_leave_days, 0) }} days</strong></div>
            @else
                <div style="grid-column: span 2; color: var(--text-muted);">No payroll profile configured for this staff member yet.</div>
            @endif
        </div>
    </div>

    <div class="glass-panel" style="overflow: hidden;">
        <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
            <h2 style="font-size: 1.05rem; font-weight: 700;">Salary Advances History</h2>
        </div>
        <div class="custom-table-container" style="max-height: 240px; overflow-y: auto;">
            <table class="custom-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Amount</th>
                        <th>Method</th>
                        <th>Reason</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($advances as $adv)
                        <tr>
                            <td>{{ $adv->advance_date?->format('Y-m-d') }}</td>
                            <td style="font-weight: 700;">{{ $baseCurrency->symbol }}{{ number_format((float) $adv->amount, 2) }}</td>
                            <td>{{ strtoupper(str_replace('_', ' ', $adv->payment_method)) }}</td>
                            <td style="font-size: 0.8rem; color: var(--text-muted);">{{ $adv->reason ?: '-' }}</td>
                            <td><span class="badge">{{ strtoupper($adv->status) }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" style="text-align: center; color: var(--text-muted); padding: 1.25rem;">No salary advances recorded.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- PAY STUBS --}}
<div class="glass-panel" style="margin-bottom: 1.5rem; overflow: hidden;">
    <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
        <h2 style="font-size: 1.05rem; font-weight: 700;">Pay Stubs &amp; Payroll History</h2>
    </div>
    <div class="custom-table-container" style="max-height: 260px; overflow-y: auto;">
        <table class="custom-table">
            <thead>
                <tr>
                    <th>Run #</th>
                    <th>Period</th>
                    <th>Gross Pay</th>
                    <th>Deductions</th>
                    <th>Advances Ded.</th>
                    <th>Net Pay</th>
                    <th>Run Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse($payStubs as $stub)
                    <tr>
                        <td style="font-weight: 700;">{{ $stub->payrollRun?->run_number ?? ('#' . $stub->payroll_run_id) }}</td>
                        <td>{{ $stub->payrollRun?->period_start?->format('Y-m-d') }} to {{ $stub->payrollRun?->period_end?->format('Y-m-d') }}</td>
                        <td>{{ $baseCurrency->symbol }}{{ number_format((float) $stub->gross_pay, 2) }}</td>
                        <td>{{ $baseCurrency->symbol }}{{ number_format((float) $stub->total_deductions, 2) }}</td>
                        <td>{{ $baseCurrency->symbol }}{{ number_format((float) $stub->salary_advances, 2) }}</td>
                        <td style="font-weight: 700; color: var(--accent-emerald);">{{ $baseCurrency->symbol }}{{ number_format((float) $stub->net_pay, 2) }}</td>
                        <td><span class="badge">{{ strtoupper($stub->payrollRun?->status ?? 'draft') }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="7" style="text-align: center; color: var(--text-muted); padding: 1.25rem;">No payroll run items yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endif

{{-- TICKETS & ENTRY RECORDS --}}
<div class="grid-2" style="align-items: start;">
    <div class="glass-panel" style="overflow: hidden;">
        <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
            <h2 style="font-size: 1.05rem; font-weight: 700;">Recent Tickets / Sales Attributed</h2>
        </div>
        <div class="custom-table-container" style="max-height: 320px; overflow-y: auto;">
            <table class="custom-table">
                <thead>
                    <tr>
                        <th>Sale #</th>
                        <th>Date</th>
                        <th>Customer / Table</th>
                        <th>Method</th>
                        <th>Total</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($recentTickets as $ticket)
                        <tr>
                            <td style="font-weight: 700;">#{{ $ticket->id }}</td>
                            <td style="font-size: 0.8rem;">{{ $ticket->created_at?->format('Y-m-d H:i') }}</td>
                            <td>{{ $ticket->customer_name ?: 'Walk-in' }}</td>
                            <td>{{ strtoupper($ticket->payment_method) }}</td>
                            <td style="font-weight: 700; color: var(--accent-emerald);">{{ $baseCurrency->symbol }}{{ number_format((float) $ticket->total, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" style="text-align: center; color: var(--text-muted); padding: 1.25rem;">No tickets attributed to this staff member.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="glass-panel" style="overflow: hidden;">
        <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
            <h2 style="font-size: 1.05rem; font-weight: 700;">Entry &amp; Attendance Records</h2>
        </div>
        <div class="custom-table-container" style="max-height: 320px; overflow-y: auto;">
            <table class="custom-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Check-In</th>
                        <th>Check-Out</th>
                        <th>Hours</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($attendances as $att)
                        <tr>
                            <td>{{ \Carbon\Carbon::parse($att->date)->format('Y-m-d') }}</td>
                            <td><code>{{ $att->check_in ? substr($att->check_in, 0, 5) : '-' }}</code></td>
                            <td><code>{{ $att->check_out ? substr($att->check_out, 0, 5) : 'On Shift' }}</code></td>
                            <td>{{ $att->hours_worked !== null ? number_format((float) $att->hours_worked, 2) . 'h' : '-' }}</td>
                            <td>
                                @if($att->status === 'late')
                                    <span class="badge badge-cancelled">LATE</span>
                                @else
                                    <span class="badge badge-received">{{ strtoupper($att->status) }}</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" style="text-align: center; color: var(--text-muted); padding: 1.25rem;">No attendance records yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
