@extends('layouts.app')

@section('title', "Pay Run {$run->run_number}")

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Pay Run {{ $run->run_number }} ({{ strtoupper($run->status) }})</h1>
        <p style="color: var(--text-muted); font-size: 0.88rem; margin-top: 0.25rem;">
            Period: {{ $run->period_start->format('Y-m-d') }} to {{ $run->period_end->format('Y-m-d') }} &bull; Pay Date: {{ $run->pay_date->format('Y-m-d') }}
            @if($run->isLocked())
                &bull; <strong style="color: #10b981;">Locked Snapshot</strong>
            @endif
        </p>
    </div>
    <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
        <a href="{{ route('payroll.index') }}" class="btn-secondary" style="text-decoration: none; font-size: 0.82rem;">&larr; All Runs</a>
        <a href="{{ route('payroll.runs.export_tax', $run) }}" class="btn-secondary" style="text-decoration: none; font-size: 0.82rem;">Export Tax CSV</a>
        @if($run->journalEntries->count())
            <a href="{{ route('payroll.runs.export_journal', $run) }}" class="btn-secondary" style="text-decoration: none; font-size: 0.82rem;">Export GL Journal CSV</a>
        @endif
        @if($canApproveOrConfigure && !$run->isLocked())
            <form action="{{ route('payroll.runs.approve', $run) }}" method="POST" style="margin: 0;" onsubmit="return confirm('Approve & lock figures? Once locked, historical payslips are frozen.');">
                @csrf
                <button type="submit" class="btn-primary" style="cursor: pointer;">Approve &amp; Lock Run</button>
            </form>
        @elseif($canApproveOrConfigure && $run->status === 'approved')
            <form action="{{ route('payroll.runs.journal', $run) }}" method="POST" style="margin: 0;">
                @csrf
                <button type="submit" class="btn-primary" style="cursor: pointer;">Post Disbursement Journal</button>
            </form>
        @endif
    </div>
</div>

<div class="grid-2" style="grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 1rem; margin-bottom: 1.5rem;">
    <div class="glass-panel panel-body">
        <div style="font-size: 0.78rem; color: var(--text-muted);">Total Gross</div>
        <div style="font-size: 1.25rem; font-weight: 800;">{{ $run->currency_code }} {{ number_format($run->total_gross, 2) }}</div>
    </div>
    <div class="glass-panel panel-body">
        <div style="font-size: 0.78rem; color: var(--text-muted);">Income Tax (PAYE)</div>
        <div style="font-size: 1.25rem; font-weight: 800; color: #ef4444;">{{ $run->currency_code }} {{ number_format($run->total_tax, 2) }}</div>
    </div>
    <div class="glass-panel panel-body">
        <div style="font-size: 0.78rem; color: var(--text-muted);">Social Security (Emp + Empr)</div>
        <div style="font-size: 1.25rem; font-weight: 800;">{{ $run->currency_code }} {{ number_format($run->total_social_security_employee + $run->total_social_security_employer, 2) }}</div>
    </div>
    <div class="glass-panel panel-body">
        <div style="font-size: 0.78rem; color: var(--text-muted);">Total Net Payable (Journal)</div>
        <div style="font-size: 1.25rem; font-weight: 800; color: #10b981;">{{ $run->currency_code }} {{ number_format($run->total_net, 2) }}</div>
    </div>
</div>

<div class="glass-panel" style="margin-bottom: 2rem; overflow: hidden;">
    <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
        <h2 style="font-size: 1.15rem; font-weight: 700;">Employee Gross-to-Net Worksheet</h2>
    </div>
    <div class="custom-table-container" style="overflow-x: auto;">
        <table class="custom-table">
            <thead>
                <tr>
                    <th>Employee</th>
                    <th>Inputs (Hrs / OT / Unpaid Leave / Bonus / Reimb / Retro)</th>
                    <th>Earnings Breakdown</th>
                    <th>Deductions</th>
                    <th>Net &amp; YTD</th>
                    <th>Anomalies</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach($run->items as $item)
                    <tr>
                        <td>
                            <strong>{{ $item->employee_name }}</strong><br>
                            <span style="font-size: 0.76rem; color: var(--text-muted);">{{ strtoupper($item->pay_type) }} &bull; {{ strtoupper(str_replace('_', ' ', $item->payment_method)) }}</span>
                        </td>
                        <td>
                            @if(!$run->isLocked())
                                <form action="{{ route('payroll.runs.items.update', [$run, $item]) }}" method="POST" style="display: grid; grid-template-columns: repeat(3, 82px); gap: 0.35rem; align-items: end;">
                                    @csrf
                                    <div>
                                        <label style="font-size: 0.68rem;">Hrs</label>
                                        <input class="form-input" type="number" step="0.5" name="hours_worked" value="{{ $item->hours_worked }}" style="padding: 0.3rem; font-size: 0.76rem;">
                                    </div>
                                    <div>
                                        <label style="font-size: 0.68rem;">OT Hrs</label>
                                        <input class="form-input" type="number" step="0.5" name="overtime_hours" value="{{ $item->overtime_hours }}" style="padding: 0.3rem; font-size: 0.76rem;">
                                    </div>
                                    <div>
                                        <label style="font-size: 0.68rem;">Unpaid d</label>
                                        <input class="form-input" type="number" step="0.5" name="unpaid_leave_days" value="{{ $item->unpaid_leave_days }}" style="padding: 0.3rem; font-size: 0.76rem;">
                                    </div>
                                    <div>
                                        <label style="font-size: 0.68rem;">Bonus</label>
                                        <input class="form-input" type="number" step="0.01" name="bonuses" value="{{ $item->bonuses }}" style="padding: 0.3rem; font-size: 0.76rem;">
                                    </div>
                                    <div>
                                        <label style="font-size: 0.68rem;">Reimb.</label>
                                        <input class="form-input" type="number" step="0.01" name="reimbursements" value="{{ $item->reimbursements }}" style="padding: 0.3rem; font-size: 0.76rem;">
                                    </div>
                                    <div>
                                        <label style="font-size: 0.68rem;">Retro</label>
                                        <input class="form-input" type="number" step="0.01" name="retro_adjustment" value="{{ $item->retro_adjustment }}" style="padding: 0.3rem; font-size: 0.76rem;">
                                    </div>
                                    <div>
                                        <label style="font-size: 0.68rem;">Pre-Tax</label>
                                        <input class="form-input" type="number" step="0.01" name="pretax_deductions" value="{{ $item->pretax_deductions }}" style="padding: 0.3rem; font-size: 0.76rem;">
                                    </div>
                                    <div>
                                        <label style="font-size: 0.68rem;">Post-Tax</label>
                                        <input class="form-input" type="number" step="0.01" name="posttax_deductions" value="{{ $item->posttax_deductions }}" style="padding: 0.3rem; font-size: 0.76rem;">
                                    </div>
                                    <div>
                                        <label style="font-size: 0.68rem;">Method</label>
                                        <select class="form-input" name="payment_method" style="padding: 0.3rem; font-size: 0.72rem;">
                                            <option value="mobile_money" {{ $item->payment_method === 'mobile_money' ? 'selected' : '' }}>MoMo</option>
                                            <option value="bank_transfer" {{ $item->payment_method === 'bank_transfer' ? 'selected' : '' }}>Bank</option>
                                            <option value="cash" {{ $item->payment_method === 'cash' ? 'selected' : '' }}>Cash</option>
                                            <option value="cheque" {{ $item->payment_method === 'cheque' ? 'selected' : '' }}>Cheque</option>
                                        </select>
                                    </div>
                                    <button type="submit" class="btn-secondary" style="grid-column: span 3; padding: 0.3rem; font-size: 0.75rem; cursor: pointer;">Recalculate Row</button>
                                </form>
                            @else
                                <div style="font-size: 0.78rem; color: var(--text-muted);">
                                    Hrs: {{ $item->hours_worked }} | OT: {{ $item->overtime_hours }}<br>
                                    Bonus: {{ number_format($item->bonuses, 2) }} | Retro: {{ number_format($item->retro_adjustment, 2) }}
                                </div>
                            @endif
                        </td>
                        <td style="font-size: 0.8rem;">
                            Base: {{ number_format($item->base_pay, 2) }}<br>
                            OT: {{ number_format($item->overtime_pay, 2) }} | Comm: {{ number_format($item->commission_pay, 2) }}<br>
                            <strong>Gross: {{ number_format($item->gross_pay, 2) }}</strong>
                        </td>
                        <td style="font-size: 0.8rem;">
                            Tax: {{ number_format($item->income_tax, 2) }}<br>
                            SS (Emp): {{ number_format($item->social_security_employee, 2) }}<br>
                            Other: {{ number_format($item->pretax_deductions + $item->posttax_deductions + $item->late_penalty, 2) }}
                        </td>
                        <td style="font-size: 0.82rem;">
                            <strong style="color: #10b981; font-size: 0.95rem;">{{ number_format($item->net_pay, 2) }}</strong><br>
                            <span style="font-size: 0.72rem; color: var(--text-muted);">YTD Net: {{ number_format($item->ytd_net, 2) }}</span>
                        </td>
                        <td>
                            @if(!empty($item->anomaly_flags))
                                @foreach($item->anomaly_flags as $flag)
                                    <div class="badge" style="background: rgba(239,68,68,0.14); color: #ef4444; margin-bottom: 0.25rem; display: block; white-space: normal;">
                                        {{ $flag }}
                                    </div>
                                @endforeach
                            @else
                                <span style="font-size: 0.76rem; color: #10b981;">Clear</span>
                            @endif
                        </td>
                        <td>
                            <a href="{{ route('payroll.payslip.show', $item) }}" class="btn-secondary" style="text-decoration: none; font-size: 0.76rem; padding: 0.35rem 0.65rem;">
                                Pay Stub
                            </a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

@if($run->journalEntries->count())
<div class="glass-panel" style="margin-bottom: 2rem; overflow: hidden;">
    <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
        <h2 style="font-size: 1.15rem; font-weight: 700;">Disbursement Journal Entries (Unpaid Payment Queue — No Live Payout)</h2>
    </div>
    <div class="custom-table-container" style="overflow-x: auto;">
        <table class="custom-table">
            <thead>
                <tr>
                    <th>Reference</th>
                    <th>Account</th>
                    <th>Method</th>
                    <th>Debit</th>
                    <th>Credit</th>
                    <th>Memo</th>
                </tr>
            </thead>
            <tbody>
                @foreach($run->journalEntries as $je)
                    <tr>
                        <td style="font-weight: 700;">{{ $je->reference }}</td>
                        <td>{{ $je->account_code }} — {{ $je->account_name }}</td>
                        <td>{{ $je->payment_method ? strtoupper(str_replace('_', ' ', $je->payment_method)) : '-' }}</td>
                        <td>{{ $je->debit > 0 ? number_format($je->debit, 2) : '-' }}</td>
                        <td>{{ $je->credit > 0 ? number_format($je->credit, 2) : '-' }}</td>
                        <td style="font-size: 0.8rem; color: var(--text-muted);">{{ $je->memo }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif
@endsection
