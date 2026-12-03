@extends('layouts.app')

@section('title', 'Payroll, Disbursement Journals & Statutory Compliance')

@section('content')
@php
    $activeTab = request('tab', 'runs');
@endphp
<div class="page-header">
    <div>
        <h1 class="page-title">Payroll &amp; Disbursement Journals</h1>
        <p style="color: var(--text-muted); font-size: 0.9rem; margin-top: 0.25rem;">
            Configurable tax &amp; deduction rules, automated hours/commission pulls, frozen approval snapshots, and idempotent disbursement journals (journal-only — no automated payout).
        </p>
    </div>
    <a href="{{ route('payroll.my_payslips') }}" class="btn-secondary" style="text-decoration: none; font-size: 0.84rem; font-weight: 600;">
        My Payslips
    </a>
</div>

<div style="display: flex; gap: 0.5rem; flex-wrap: wrap; margin-bottom: 1.5rem;">
    <button type="button" class="btn-secondary payroll-tab-btn" data-tab="runs" style="cursor: pointer; font-weight: 700;">Pay Runs ({{ $runs->count() }})</button>
    <button type="button" class="btn-secondary payroll-tab-btn" data-tab="profiles" style="cursor: pointer; font-weight: 700;">Employee Pay Profiles ({{ $profiles->count() }})</button>
    <button type="button" class="btn-secondary payroll-tab-btn" data-tab="policy" style="cursor: pointer; font-weight: 700;">Policy &amp; Tax Rules</button>
    <button type="button" class="btn-secondary payroll-tab-btn" data-tab="journals" style="cursor: pointer; font-weight: 700;">Journal Ledger &amp; Audit Log</button>
</div>

<details class="glass-panel" style="margin-bottom: 1.5rem;">
    <summary class="panel-body" style="cursor: pointer; font-weight: 700; font-size: 0.94rem; list-style: none; display: flex; justify-content: space-between; align-items: center;">
        <span>Payroll Terms Guide (Employee &amp; Admin Definitions)</span>
        <span style="font-size: 0.78rem; color: var(--text-muted); font-weight: 500;">Click to expand / collapse</span>
    </summary>
    <div class="panel-body" style="border-top: 1px solid var(--card-border); display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 0.85rem; font-size: 0.82rem; line-height: 1.45;">
        <div><strong>Gross Pay:</strong> Total earnings before deductions (Base Salary or Hourly Pay + Overtime + Commission + Bonus + Retro Adjustment).</div>
        <div><strong>Income Tax (PAYE):</strong> Statutory tax calculated on taxable pay above the Tax-Exempt Threshold (defaults to policy rate; editable per run or set to 0).</div>
        <div><strong>Social Security (Employee / Employer SS %):</strong> Employee pension/statutory contribution withheld from pay, plus the separate employer statutory contribution.</div>
        <div><strong>Pre-Tax vs Post-Tax Deductions:</strong> Pre-tax items lower taxable income before PAYE (e.g. pension/medical); Post-tax items (e.g. staff loans/advances) are deducted after tax.</div>
        <div><strong>Reimbursements:</strong> Non-taxable expense paybacks (transport, airtime, supplies) added directly onto Net Pay.</div>
        <div><strong>Retro Adjustment:</strong> Correction (+/-) applied in the next payroll to fix an already approved/locked historical run without altering frozen history.</div>
        <div><strong>Net Pay &amp; YTD:</strong> Final take-home pay sent via the worker's selected payment method, plus Year-to-Date totals since January 1.</div>
        <div><strong>Disbursement Journal (Journal-Only):</strong> Double-entry accounting ledger entry recording payroll expense, tax payable, and net payable with zero live cash movement.</div>
    </div>
</details>

{{-- TAB 1: PAY RUNS --}}
<div id="tab-runs" class="payroll-tab-pane">
    <div class="grid-2" style="margin-bottom: 2rem; align-items: start;">
        <div class="glass-panel">
            <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
                <h2 style="font-size: 1.15rem; font-weight: 700;">Create New Pay Run</h2>
                <p style="color: var(--text-muted); font-size: 0.84rem; margin-top: 0.2rem;">
                    Pulls approved attendance hours, late counts, and sales commissions for the selected period into an editable draft.
                </p>
            </div>
            <form action="{{ route('payroll.runs.store') }}" method="POST" class="panel-body" style="display: flex; flex-direction: column; gap: 0.9rem;">
                @csrf
                <div class="grid-2">
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" for="period_start">Period Start *</label>
                        <input class="form-input" type="date" id="period_start" name="period_start" required value="{{ now()->startOfMonth()->toDateString() }}">
                    </div>
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" for="period_end">Period End *</label>
                        <input class="form-input" type="date" id="period_end" name="period_end" required value="{{ now()->endOfMonth()->toDateString() }}">
                    </div>
                </div>
                <div class="grid-2">
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" for="pay_date">Pay Date *</label>
                        <input class="form-input" type="date" id="pay_date" name="pay_date" required value="{{ now()->endOfMonth()->toDateString() }}">
                    </div>
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" for="run_branch_id">Branch Filter (Optional)</label>
                        <select class="form-input" id="run_branch_id" name="branch_id">
                            <option value="">All Branches</option>
                            @foreach($branches as $b)
                                <option value="{{ $b->id }}">{{ $b->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="run_notes">Notes</label>
                    <input class="form-input" type="text" id="run_notes" name="notes" placeholder="e.g. December monthly payroll batch">
                </div>
                @if($canConfigureOrApprove)
                <div class="grid-2" style="grid-template-columns: 1fr 1fr 1fr; gap: 0.65rem;">
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" for="run_tax_rate" style="font-size: 0.78rem;">Income Tax (PAYE) %</label>
                        <input class="form-input" type="number" step="0.01" min="0" max="100" id="run_tax_rate" name="tax_rate_percent" value="{{ old('tax_rate_percent', $policy->tax_rate_percent) }}">
                        <small style="color: var(--text-muted); font-size: 0.7rem;">Pre-filled from policy (set to 0 if not applicable).</small>
                    </div>
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" for="run_ss_emp" style="font-size: 0.78rem;">Employee SS %</label>
                        <input class="form-input" type="number" step="0.01" min="0" max="50" id="run_ss_emp" name="social_security_employee_percent" value="{{ old('social_security_employee_percent', $policy->social_security_employee_percent) }}">
                        <small style="color: var(--text-muted); font-size: 0.7rem;">Deducted from employee gross.</small>
                    </div>
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" for="run_ss_empr" style="font-size: 0.78rem;">Employer SS %</label>
                        <input class="form-input" type="number" step="0.01" min="0" max="50" id="run_ss_empr" name="social_security_employer_percent" value="{{ old('social_security_employer_percent', $policy->social_security_employer_percent) }}">
                        <small style="color: var(--text-muted); font-size: 0.7rem;">Employer statutory cost.</small>
                    </div>
                </div>
                @endif
                <button type="submit" class="btn-primary" style="width: auto; align-self: flex-start;">
                    Generate Draft Pay Run
                </button>
            </form>
        </div>

        <div class="glass-panel">
            <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
                <h2 style="font-size: 1.15rem; font-weight: 700;">Active Policy Snapshot</h2>
                <p style="color: var(--text-muted); font-size: 0.84rem; margin-top: 0.2rem;">Rules applied automatically to new runs:</p>
            </div>
            <div class="panel-body" style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.75rem; font-size: 0.88rem;">
                <div><span style="color: var(--text-muted);">Schedule:</span> <strong>{{ strtoupper($policy->pay_schedule) }}</strong></div>
                <div><span style="color: var(--text-muted);">Currency:</span> <strong>{{ $policy->currency_code }}</strong></div>
                <div><span style="color: var(--text-muted);">Income Tax:</span> <strong>{{ number_format($policy->tax_rate_percent, 2) }}%</strong></div>
                <div><span style="color: var(--text-muted);">Tax-Free Threshold:</span> <strong>{{ number_format($policy->tax_exempt_threshold, 2) }}</strong></div>
                <div><span style="color: var(--text-muted);">Employee SS:</span> <strong>{{ number_format($policy->social_security_employee_percent, 2) }}%</strong></div>
                <div><span style="color: var(--text-muted);">Employer SS:</span> <strong>{{ number_format($policy->social_security_employer_percent, 2) }}%</strong></div>
                <div><span style="color: var(--text-muted);">OT Multiplier:</span> <strong>{{ number_format($policy->overtime_multiplier, 2) }}x</strong></div>
                <div><span style="color: var(--text-muted);">Default Method:</span> <strong>{{ strtoupper(str_replace('_', ' ', $policy->default_payment_method)) }}</strong></div>
                @if($canConfigureOrApprove)
                    <div style="grid-column: span 2; padding-top: 0.5rem; border-top: 1px solid var(--card-border); display: flex; justify-content: space-between; align-items: center; gap: 0.5rem; flex-wrap: wrap;">
                        <small style="color: var(--text-muted); font-size: 0.74rem;">Change defaults here or override % directly per pay run.</small>
                        <button type="button" class="btn-secondary" style="font-size: 0.78rem; padding: 0.35rem 0.75rem; cursor: pointer;" onclick="window.activatePayrollTab && window.activatePayrollTab('policy')">
                            Edit Tax &amp; Policy Rules
                        </button>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="glass-panel" style="overflow: hidden;">
        <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
            <h2 style="font-size: 1.15rem; font-weight: 700;">Payroll Runs History</h2>
        </div>
        <div class="custom-table-container" style="overflow-x: auto;">
            <table class="custom-table">
                <thead>
                    <tr>
                        <th>Run #</th>
                        <th>Period</th>
                        <th>Pay Date</th>
                        <th>Gross</th>
                        <th>Tax &amp; Ded.</th>
                        <th>Net Payable</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($runs as $run)
                        <tr>
                            <td style="font-weight: 700;">{{ $run->run_number }}</td>
                            <td>{{ $run->period_start->format('Y-m-d') }} &rarr; {{ $run->period_end->format('Y-m-d') }}</td>
                            <td>{{ $run->pay_date->format('Y-m-d') }}</td>
                            <td>{{ $run->currency_code }} {{ number_format($run->total_gross, 2) }}</td>
                            <td>{{ $run->currency_code }} {{ number_format($run->total_deductions, 2) }}</td>
                            <td style="font-weight: 700; color: #10b981;">{{ $run->currency_code }} {{ number_format($run->total_net, 2) }}</td>
                            <td>
                                <span class="badge" style="background: {{ $run->status === 'journaled' ? 'rgba(16,185,129,0.16)' : ($run->status === 'approved' ? 'rgba(59,130,246,0.16)' : 'rgba(245,158,11,0.16)') }}; color: {{ $run->status === 'journaled' ? '#10b981' : ($run->status === 'approved' ? '#3b82f6' : '#d97706') }};">
                                    {{ strtoupper($run->status) }}
                                </span>
                            </td>
                            <td>
                                <a href="{{ route('payroll.runs.show', $run) }}" class="btn-secondary" style="text-decoration: none; font-size: 0.78rem; padding: 0.35rem 0.7rem;">
                                    Open &amp; Review
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" style="text-align: center; color: var(--text-muted); padding: 1.75rem;">No payroll runs generated yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- TAB 2: EMPLOYEE PROFILES --}}
<div id="tab-profiles" class="payroll-tab-pane" style="display: none;">
    <div class="grid-2" style="align-items: start;">
        @if($canConfigureOrApprove)
        <div class="glass-panel">
            <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
                <h2 style="font-size: 1.15rem; font-weight: 700;">Setup / Update Employee Pay Profile</h2>
                <p style="color: var(--text-muted); font-size: 0.84rem; margin-top: 0.2rem;">Configure pay structure (salaried, hourly, commission, hybrid) and disbursement method.</p>
            </div>
            <form action="{{ route('payroll.profiles.store') }}" method="POST" class="panel-body" style="display: flex; flex-direction: column; gap: 0.9rem;">
                @csrf
                <div class="grid-2">
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" for="prof_user_id">Staff Member *</label>
                        <select class="form-input" id="prof_user_id" name="user_id" required>
                            <option value="">-- Select Staff --</option>
                            @foreach($staffUsers as $staff)
                                <option value="{{ $staff->id }}">{{ $staff->name }} ({{ strtoupper($staff->role) }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" for="prof_branch_id">Branch</label>
                        <select class="form-input" id="prof_branch_id" name="branch_id">
                            <option value="">All / Default Branch</option>
                            @foreach($branches as $b)
                                <option value="{{ $b->id }}">{{ $b->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="grid-2" style="grid-template-columns: 1fr 1fr 1fr 1fr; gap: 0.65rem;">
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" style="font-size: 0.78rem;">Pay Type *</label>
                        <select class="form-input" name="pay_type" required>
                            <option value="salaried">Salaried</option>
                            <option value="hourly">Hourly</option>
                            <option value="commission">Commission</option>
                            <option value="hybrid">Hybrid</option>
                        </select>
                        <small style="color: var(--text-muted); font-size: 0.7rem;">Fixed salary, hourly, commission, or combined hybrid.</small>
                    </div>
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" style="font-size: 0.78rem;">Base Salary</label>
                        <input class="form-input" type="number" step="0.01" min="0" name="base_salary" required value="0">
                        <small style="color: var(--text-muted); font-size: 0.7rem;">Fixed period pay before extras.</small>
                    </div>
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" style="font-size: 0.78rem;">Hourly Rate</label>
                        <input class="form-input" type="number" step="0.01" min="0" name="hourly_rate" required value="0">
                        <small style="color: var(--text-muted); font-size: 0.7rem;">Used for hourly &amp; overtime pay.</small>
                    </div>
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" style="font-size: 0.78rem;">Commission %</label>
                        <input class="form-input" type="number" step="0.01" min="0" max="100" name="commission_rate_percent" required value="0">
                        <small style="color: var(--text-muted); font-size: 0.7rem;">Share of worker's sales total.</small>
                    </div>
                </div>
                <div class="grid-2" style="grid-template-columns: 1fr 1fr 1fr; gap: 0.65rem;">
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" style="font-size: 0.78rem;">Payment Method *</label>
                        <select class="form-input" name="payment_method" required>
                            <option value="mobile_money">Mobile Money</option>
                            <option value="bank_transfer">Bank Transfer</option>
                            <option value="cash">Cash</option>
                            <option value="cheque">Cheque</option>
                        </select>
                    </div>
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" style="font-size: 0.78rem;">Mobile Money Provider</label>
                        <input class="form-input" type="text" name="mobile_money_provider" placeholder="MTN / Airtel">
                    </div>
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" style="font-size: 0.78rem;">Mobile Money Number</label>
                        <input class="form-input" type="text" name="mobile_money_number" placeholder="077...">
                    </div>
                </div>
                <div class="grid-2" style="grid-template-columns: 1fr 1fr 1fr; gap: 0.65rem;">
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" style="font-size: 0.78rem;">Bank Name</label>
                        <input class="form-input" type="text" name="bank_name" placeholder="Stanbic / Equity">
                    </div>
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" style="font-size: 0.78rem;">Bank Account #</label>
                        <input class="form-input" type="text" name="bank_account_number">
                    </div>
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" style="font-size: 0.78rem;">TIN / Tax ID</label>
                        <input class="form-input" type="text" name="tax_id">
                    </div>
                </div>
                <div class="grid-2" style="grid-template-columns: 1fr 1fr 1fr 1fr; gap: 0.65rem;">
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" style="font-size: 0.78rem;">Annual Leave Days</label>
                        <input class="form-input" type="number" step="0.5" min="0" name="annual_leave_days" required value="21">
                        <small style="color: var(--text-muted); font-size: 0.7rem;">Yearly paid leave entitlement.</small>
                    </div>
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" style="font-size: 0.78rem;">Leave Balance</label>
                        <input class="form-input" type="number" step="0.5" min="0" name="leave_balance_days" required value="21">
                        <small style="color: var(--text-muted); font-size: 0.7rem;">Remaining paid days available.</small>
                    </div>
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" style="font-size: 0.78rem;">Pre-Tax Ded.</label>
                        <input class="form-input" type="number" step="0.01" min="0" name="default_pretax_deduction" required value="0">
                        <small style="color: var(--text-muted); font-size: 0.7rem;">Subtracted before PAYE tax (e.g. pension).</small>
                    </div>
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" style="font-size: 0.78rem;">Post-Tax Ded.</label>
                        <input class="form-input" type="number" step="0.01" min="0" name="default_posttax_deduction" required value="0">
                        <small style="color: var(--text-muted); font-size: 0.7rem;">Subtracted after tax (e.g. loan advance).</small>
                    </div>
                </div>
                <label style="font-size: 0.84rem; display: inline-flex; gap: 0.45rem; align-items: center;">
                    <input type="checkbox" name="is_active" value="1" checked> Active on Payroll Runs
                </label>
                <button type="submit" class="btn-primary" style="width: auto; align-self: flex-start;">Save Employee Profile</button>
            </form>
        </div>
        @endif

        <div class="glass-panel" style="overflow: hidden;">
            <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
                <h2 style="font-size: 1.15rem; font-weight: 700;">Configured Workers</h2>
            </div>
            <div class="custom-table-container" style="overflow-x: auto;">
                <table class="custom-table">
                    <thead>
                        <tr>
                            <th>Employee</th>
                            <th>Pay Type</th>
                            <th>Base / Rate</th>
                            <th>Method</th>
                            <th>Leave Bal</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($profiles as $prof)
                            <tr>
                                <td style="font-weight: 700;">{{ $prof->user?->name ?? 'Staff #' . $prof->user_id }}</td>
                                <td><span class="badge">{{ strtoupper($prof->pay_type) }}</span></td>
                                <td style="font-size: 0.82rem;">
                                    Base: {{ number_format($prof->base_salary, 2) }}<br>
                                    Hr: {{ number_format($prof->hourly_rate, 2) }} | Comm: {{ number_format($prof->commission_rate_percent, 1) }}%
                                </td>
                                <td style="font-size: 0.8rem;">
                                    <strong>{{ strtoupper(str_replace('_', ' ', $prof->payment_method)) }}</strong><br>
                                    <span style="color: var(--text-muted);">{{ $prof->paymentDestinationLabel() ?: '-' }}</span>
                                </td>
                                <td>{{ number_format($prof->leave_balance_days, 1) }} / {{ number_format($prof->annual_leave_days, 0) }}d</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" style="text-align: center; color: var(--text-muted); padding: 1.5rem;">No employee payroll profiles configured yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

{{-- TAB 3: POLICY & TAX RULES --}}
<div id="tab-policy" class="payroll-tab-pane" style="display: none;">
    <div class="glass-panel" style="max-width: 780px;">
        <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
            <h2 style="font-size: 1.15rem; font-weight: 700;">Configurable Payroll, Tax &amp; Anomaly Rules</h2>
            <p style="color: var(--text-muted); font-size: 0.84rem; margin-top: 0.2rem;">Changes apply to new pay runs only; approved historical runs stay frozen.</p>
        </div>
        <form action="{{ route('payroll.policy.update') }}" method="POST" class="panel-body" style="display: flex; flex-direction: column; gap: 1rem;">
            @csrf
            <div class="grid-2">
                <div class="form-group" style="margin: 0;">
                    <label class="form-label">Pay Schedule *</label>
                    <select class="form-input" name="pay_schedule" {{ !$canConfigureOrApprove ? 'disabled' : '' }}>
                        <option value="monthly" {{ $policy->pay_schedule === 'monthly' ? 'selected' : '' }}>Monthly</option>
                        <option value="biweekly" {{ $policy->pay_schedule === 'biweekly' ? 'selected' : '' }}>Bi-Weekly</option>
                        <option value="weekly" {{ $policy->pay_schedule === 'weekly' ? 'selected' : '' }}>Weekly</option>
                    </select>
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label">Default Payment Method *</label>
                    <select class="form-input" name="default_payment_method" {{ !$canConfigureOrApprove ? 'disabled' : '' }}>
                        <option value="mobile_money" {{ $policy->default_payment_method === 'mobile_money' ? 'selected' : '' }}>Mobile Money</option>
                        <option value="bank_transfer" {{ $policy->default_payment_method === 'bank_transfer' ? 'selected' : '' }}>Bank Transfer</option>
                        <option value="cash" {{ $policy->default_payment_method === 'cash' ? 'selected' : '' }}>Cash</option>
                        <option value="cheque" {{ $policy->default_payment_method === 'cheque' ? 'selected' : '' }}>Cheque</option>
                    </select>
                </div>
            </div>
            <div class="grid-2" style="grid-template-columns: 1fr 1fr 1fr; gap: 0.75rem;">
                <div class="form-group" style="margin: 0;">
                    <label class="form-label">Currency Code *</label>
                    <input class="form-input" type="text" name="currency_code" value="{{ $policy->currency_code }}" required {{ !$canConfigureOrApprove ? 'readonly' : '' }}>
                    <small style="color: var(--text-muted); font-size: 0.72rem;">3-letter currency code shown on payslips.</small>
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label">Overtime Multiplier *</label>
                    <input class="form-input" type="number" step="0.05" name="overtime_multiplier" value="{{ $policy->overtime_multiplier }}" required {{ !$canConfigureOrApprove ? 'readonly' : '' }}>
                    <small style="color: var(--text-muted); font-size: 0.72rem;">Hourly overtime rate multiplier (e.g. 1.5x normal rate).</small>
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label">Std Monthly Hours *</label>
                    <input class="form-input" type="number" step="0.5" name="standard_monthly_hours" value="{{ $policy->standard_monthly_hours }}" required {{ !$canConfigureOrApprove ? 'readonly' : '' }}>
                    <small style="color: var(--text-muted); font-size: 0.72rem;">Expected monthly hours used for hourly/salaried baseline.</small>
                </div>
            </div>
            <div class="grid-2" style="grid-template-columns: 1fr 1fr 1fr; gap: 0.75rem;">
                <div class="form-group" style="margin: 0;">
                    <label class="form-label">Income Tax (PAYE) % *</label>
                    <input class="form-input" type="number" step="0.01" name="tax_rate_percent" value="{{ $policy->tax_rate_percent }}" required {{ !$canConfigureOrApprove ? 'readonly' : '' }}>
                    <small style="color: var(--text-muted); font-size: 0.72rem;">Default % withheld above threshold. Set to 0 to disable tax.</small>
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label">Tax-Exempt Threshold *</label>
                    <input class="form-input" type="number" step="0.01" name="tax_exempt_threshold" value="{{ $policy->tax_exempt_threshold }}" required {{ !$canConfigureOrApprove ? 'readonly' : '' }}>
                    <small style="color: var(--text-muted); font-size: 0.72rem;">Tax-free earnings band before PAYE tax begins.</small>
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label">Late Penalty / Day *</label>
                    <input class="form-input" type="number" step="0.01" name="late_penalty_amount" value="{{ $policy->late_penalty_amount }}" required {{ !$canConfigureOrApprove ? 'readonly' : '' }}>
                    <small style="color: var(--text-muted); font-size: 0.72rem;">Post-tax deduction charged per late attendance day.</small>
                </div>
            </div>
            <div class="grid-2" style="grid-template-columns: 1fr 1fr 1fr; gap: 0.75rem;">
                <div class="form-group" style="margin: 0;">
                    <label class="form-label">Employee SS / Pension % *</label>
                    <input class="form-input" type="number" step="0.01" name="social_security_employee_percent" value="{{ $policy->social_security_employee_percent }}" required {{ !$canConfigureOrApprove ? 'readonly' : '' }}>
                    <small style="color: var(--text-muted); font-size: 0.72rem;">Employee statutory pension % withheld from gross pay.</small>
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label">Employer SS / Pension % *</label>
                    <input class="form-input" type="number" step="0.01" name="social_security_employer_percent" value="{{ $policy->social_security_employer_percent }}" required {{ !$canConfigureOrApprove ? 'readonly' : '' }}>
                    <small style="color: var(--text-muted); font-size: 0.72rem;">Company statutory contribution (logged on journal, not deducted).</small>
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label">Pay Spike Anomaly Alert % *</label>
                    <input class="form-input" type="number" step="0.5" name="anomaly_spike_percent" value="{{ $policy->anomaly_spike_percent }}" required {{ !$canConfigureOrApprove ? 'readonly' : '' }}>
                    <small style="color: var(--text-muted); font-size: 0.72rem;">Flags employees whose pay jumps by more than this % vs last run.</small>
                </div>
            </div>
            @if($canConfigureOrApprove)
                <button type="submit" class="btn-primary" style="width: auto; align-self: flex-start;">Save Policy Rules</button>
            @endif
        </form>
    </div>
</div>

{{-- TAB 4: JOURNAL LEDGER & AUDIT LOG --}}
<div id="tab-journals" class="payroll-tab-pane" style="display: none;">
    <div class="glass-panel" style="margin-bottom: 2rem; overflow: hidden;">
        <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
            <h2 style="font-size: 1.15rem; font-weight: 700;">Posted Disbursement Journal Entries (No Live Money Moved)</h2>
        </div>
        <div class="custom-table-container" style="overflow-x: auto;">
            <table class="custom-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Reference</th>
                        <th>Account</th>
                        <th>Payment Method</th>
                        <th>Debit</th>
                        <th>Credit</th>
                        <th>Memo</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($recentJournals as $je)
                        <tr>
                            <td>{{ $je->entry_date?->format('Y-m-d') }}</td>
                            <td style="font-weight: 700;">{{ $je->reference }}</td>
                            <td>{{ $je->account_code }} — {{ $je->account_name }}</td>
                            <td>{{ $je->payment_method ? strtoupper(str_replace('_', ' ', $je->payment_method)) : '-' }}</td>
                            <td style="font-weight: 600;">{{ $je->debit > 0 ? number_format($je->debit, 2) : '-' }}</td>
                            <td style="font-weight: 600;">{{ $je->credit > 0 ? number_format($je->credit, 2) : '-' }}</td>
                            <td style="font-size: 0.8rem; color: var(--text-muted);">{{ $je->memo }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" style="text-align: center; color: var(--text-muted); padding: 1.5rem;">No journal entries posted yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="glass-panel" style="overflow: hidden;">
        <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
            <h2 style="font-size: 1.15rem; font-weight: 700;">Immutable Payroll Audit Trail</h2>
        </div>
        <div class="custom-table-container" style="overflow-x: auto;">
            <table class="custom-table">
                <thead>
                    <tr>
                        <th>Timestamp</th>
                        <th>Actor</th>
                        <th>Run</th>
                        <th>Action</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($auditLogs as $log)
                        <tr>
                            <td>{{ $log->created_at?->format('Y-m-d H:i:s') }}</td>
                            <td>{{ $log->user?->name ?? 'System' }}</td>
                            <td>{{ $log->payrollRun?->run_number ?? '-' }}</td>
                            <td><span class="badge">{{ strtoupper($log->action) }}</span></td>
                            <td style="font-size: 0.78rem; color: var(--text-muted);">{{ json_encode($log->details) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" style="text-align: center; color: var(--text-muted); padding: 1.5rem;">No audit logs yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const btns = document.querySelectorAll('.payroll-tab-btn');
    const panes = document.querySelectorAll('.payroll-tab-pane');
    const activate = (tab) => {
        panes.forEach(p => p.style.display = (p.id === `tab-${tab}`) ? 'block' : 'none');
        btns.forEach(b => {
            const active = b.dataset.tab === tab;
            b.style.background = active ? 'var(--primary)' : '';
            b.style.color = active ? '#fff' : '';
        });
    };
    btns.forEach(b => b.addEventListener('click', () => activate(b.dataset.tab)));
    window.activatePayrollTab = activate;
    activate(@json($activeTab));
});
</script>
@endsection
