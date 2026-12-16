@extends('layouts.app')

@section('title', 'Payroll, Disbursement Journals & Statutory Compliance')

@section('content')
@php
    $activeTab = request('tab', 'runs');
    $jurisdiction = $jurisdiction ?? \App\Support\PayrollJurisdiction::get($policy->country_code ?? 'UG');
    $isKenya = strtoupper((string) ($policy->country_code ?? 'UG')) === 'KE';
@endphp
<div class="page-header">
    <div>
        <h1 class="page-title">Payroll &amp; Disbursement Journals</h1>
        <p style="color: var(--text-muted); font-size: 0.9rem; margin-top: 0.25rem;">
            {{ $jurisdiction['name'] }} ({{ $policy->currency_code }}) &bull; {{ $jurisdiction['payroll_summary'] }} &bull; Frozen approval snapshots &amp; idempotent disbursement journals.
        </p>
    </div>
    <div style="display: flex; align-items: center; gap: 0.6rem; flex-wrap: wrap;">
        <span class="badge" style="background: rgba(16, 185, 129, 0.14); color: #10b981; font-weight: 700;">
            {{ $jurisdiction['name'] }} &bull; {{ $policy->currency_code }} ({{ $jurisdiction['tax_authority'] }})
        </span>
        <a href="{{ route('payroll.my_payslips') }}" class="btn-secondary" style="text-decoration: none; font-size: 0.84rem; font-weight: 600;">
            My Payslips
        </a>
    </div>
</div>

<div style="display: flex; gap: 0.5rem; flex-wrap: wrap; margin-bottom: 1.5rem;">
    <button type="button" class="btn-secondary payroll-tab-btn" data-tab="runs" style="cursor: pointer; font-weight: 700;">Pay Runs ({{ $runs->count() }})</button>
    <button type="button" class="btn-secondary payroll-tab-btn" data-tab="profiles" style="cursor: pointer; font-weight: 700;">Employee Pay Profiles ({{ $profiles->count() }})</button>
    <button type="button" class="btn-secondary payroll-tab-btn" data-tab="advances" style="cursor: pointer; font-weight: 700;">Salary Advances ({{ $advances->where('status', 'pending')->count() }} Pending)</button>
    <button type="button" class="btn-secondary payroll-tab-btn" data-tab="policy" style="cursor: pointer; font-weight: 700;">Policy &amp; Tax Rules</button>
    <button type="button" class="btn-secondary payroll-tab-btn" data-tab="journals" style="cursor: pointer; font-weight: 700;">Journal Ledger &amp; Audit Log</button>
</div>

<details class="glass-panel" style="margin-bottom: 1.5rem;">
    <summary class="panel-body" style="cursor: pointer; font-weight: 700; font-size: 0.94rem; list-style: none; display: flex; justify-content: space-between; align-items: center;">
        <span>Payroll Terms Guide (Employee &amp; Admin Definitions)</span>
        <span style="font-size: 0.78rem; color: var(--text-muted); font-weight: 500;">Click to expand / collapse</span>
    </summary>
    <div class="panel-body" style="border-top: 1px solid var(--card-border); display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 0.85rem; font-size: 0.82rem; line-height: 1.45;">
        <div><strong>Gross Earnings:</strong> Total pay before deductions (Basic/Hourly Pay + Overtime + Taxable &amp; Non-Taxable Allowances + Commissions + Bonuses + Reimbursements).</div>
        <div><strong>Earnings Adjustments:</strong> Penalties deducted before statutory charges (Absenteeism, Attendance Irregularities, Early Checkout, Lateness, Unpaid Leave, Task Penalties).</div>
        @if($isKenya)
            <div><strong>NSSF Tier I &amp; Tier II (Kenya):</strong> Statutory 6% pension split between Tier I (first KES {{ number_format($policy->nssf_tier1_limit ?? 9000, 0) }}) and Tier II (up to KES {{ number_format($policy->nssf_tier2_limit ?? 108000, 0) }}), deducted pre-tax.</div>
            <div><strong>SHIF (2.75%) &amp; Housing Levy (1.5%):</strong> Kenya pre-tax statutory health fund (min KES {{ number_format($policy->shif_min_amount ?? 300, 0) }}) and Affordable Housing Levy matched 1.5% by employer.</div>
            <div><strong>KRA PAYE &amp; Personal Relief:</strong> Progressive monthly Kenya tax bands above KES 24,000 less monthly Personal Relief (KES {{ number_format($policy->personal_relief_amount ?? 2400, 0) }}).</div>
        @else
            <div><strong>URA PAYE (Uganda):</strong> Progressive monthly income tax brackets (0% up to UGX 235,000, then 10% / 20% / 30% / 40%), or custom flat % if selected.</div>
            <div><strong>NSSF Uganda (5% / 10%):</strong> Employee contributes {{ number_format($policy->social_security_employee_percent, 1) }}% and Employer contributes {{ number_format($policy->social_security_employer_percent, 1) }}% statutory NSSF.</div>
        @endif
        <div><strong>Pre-Tax vs Post-Tax &amp; Advances:</strong> Pre-tax items lower taxable pay; Post-tax deductions and Salary Advances are subtracted after tax calculation.</div>
        <div><strong>Net Pay &amp; YTD:</strong> Final take-home amount queued for payout via the selected payment channel, plus cumulative Year-to-Date totals.</div>
        <div><strong>Disbursement Journal (Journal-Only):</strong> Balanced double-entry accounting ledger entries with zero automated money movement.</div>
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
            <form action="{{ route('payroll.runs.store') }}" method="POST"
                  data-confirm-title="Save Pay Run as Draft?"
                  data-confirm="Do you want to generate and save this payroll batch as an editable draft?"
                  data-confirm-ok="Okay, Save as Draft"
                  data-confirm-tone="primary"
                  class="panel-body" style="display: flex; flex-direction: column; gap: 0.9rem;">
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
                <input type="hidden" name="has_statutory_toggles" value="1">
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="run_calc_mode" style="font-size: 0.78rem;">Tax Calculation Mode</label>
                    <select class="form-input" id="run_calc_mode" name="tax_calculation_mode">
                        <option value="statutory" {{ ($policy->tax_calculation_mode ?? 'statutory') === 'statutory' ? 'selected' : '' }}>
                            {{ $jurisdiction['name'] }} Statutory Tables ({{ $jurisdiction['tax_authority'] }})
                        </option>
                        <option value="flat" {{ ($policy->tax_calculation_mode ?? 'statutory') === 'flat' ? 'selected' : '' }}>
                            Custom Flat Rate %
                        </option>
                    </select>
                </div>
                <div style="display: flex; gap: 0.9rem; flex-wrap: wrap; font-size: 0.8rem; padding: 0.55rem 0.75rem; border-radius: 8px; border: 1px solid var(--card-border);">
                    <label style="display: inline-flex; gap: 0.35rem; align-items: center; cursor: pointer;">
                        <input type="checkbox" name="apply_paye" value="1" {{ ($policy->apply_paye ?? true) ? 'checked' : '' }}> Apply PAYE Tax
                    </label>
                    <label style="display: inline-flex; gap: 0.35rem; align-items: center; cursor: pointer;">
                        <input type="checkbox" name="apply_nssf" value="1" {{ ($policy->apply_nssf ?? true) ? 'checked' : '' }}> Apply NSSF / SS
                    </label>
                    @if($isKenya)
                        <label style="display: inline-flex; gap: 0.35rem; align-items: center; cursor: pointer;">
                            <input type="checkbox" name="apply_shif" value="1" {{ ($policy->apply_shif ?? true) ? 'checked' : '' }}> Apply SHIF ({{ number_format($policy->shif_rate_percent ?? 2.75, 2) }}%)
                        </label>
                        <label style="display: inline-flex; gap: 0.35rem; align-items: center; cursor: pointer;">
                            <input type="checkbox" name="apply_housing_levy" value="1" {{ ($policy->apply_housing_levy ?? true) ? 'checked' : '' }}> Apply Housing Levy ({{ number_format($policy->housing_levy_percent ?? 1.50, 2) }}%)
                        </label>
                    @endif
                </div>
                <div class="grid-2" style="grid-template-columns: 1fr 1fr 1fr; gap: 0.65rem;">
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" for="run_tax_rate" style="font-size: 0.78rem;">Flat Tax % (if Flat Mode)</label>
                        <input class="form-input" type="number" step="0.01" min="0" max="100" id="run_tax_rate" name="tax_rate_percent" value="{{ old('tax_rate_percent', $policy->tax_rate_percent) }}">
                        <small style="color: var(--text-muted); font-size: 0.7rem;">Used in Custom Flat Mode (set to 0 if tax-free).</small>
                    </div>
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" for="run_ss_emp" style="font-size: 0.78rem;">Employee NSSF/SS %</label>
                        <input class="form-input" type="number" step="0.01" min="0" max="50" id="run_ss_emp" name="social_security_employee_percent" value="{{ old('social_security_employee_percent', $policy->social_security_employee_percent) }}">
                        <small style="color: var(--text-muted); font-size: 0.7rem;">Deducted from employee gross.</small>
                    </div>
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" for="run_ss_empr" style="font-size: 0.78rem;">Employer NSSF/SS %</label>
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
                <p style="color: var(--text-muted); font-size: 0.84rem; margin-top: 0.2rem;">Locked country rules &amp; defaults applied to new runs:</p>
            </div>
            <div class="panel-body" style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.75rem; font-size: 0.88rem;">
                <div><span style="color: var(--text-muted);">Country / Tax Body:</span> <strong>{{ $jurisdiction['name'] }} ({{ $jurisdiction['tax_authority'] }})</strong></div>
                <div><span style="color: var(--text-muted);">Locked Currency:</span> <strong>{{ $policy->currency_code }}</strong></div>
                <div><span style="color: var(--text-muted);">Tax Mode:</span> <strong>{{ strtoupper($policy->tax_calculation_mode ?? 'statutory') }}</strong></div>
                <div><span style="color: var(--text-muted);">Schedule:</span> <strong>{{ strtoupper($policy->pay_schedule) }}</strong></div>
                @if($isKenya)
                    <div><span style="color: var(--text-muted);">NSSF Tier I/II:</span> <strong>{{ ($policy->apply_nssf ?? true) ? number_format($policy->nssf_rate_percent ?? 6, 1) . '% (T1/T2)' : 'OFF' }}</strong></div>
                    <div><span style="color: var(--text-muted);">SHIF:</span> <strong>{{ ($policy->apply_shif ?? true) ? number_format($policy->shif_rate_percent ?? 2.75, 2) . '%' : 'OFF' }}</strong></div>
                    <div><span style="color: var(--text-muted);">Housing Levy:</span> <strong>{{ ($policy->apply_housing_levy ?? true) ? number_format($policy->housing_levy_percent ?? 1.5, 2) . '%' : 'OFF' }}</strong></div>
                    <div><span style="color: var(--text-muted);">Personal Relief:</span> <strong>{{ $policy->currency_code }} {{ number_format($policy->personal_relief_amount ?? 2400, 0) }}</strong></div>
                @else
                    <div><span style="color: var(--text-muted);">PAYE:</span> <strong>{{ ($policy->apply_paye ?? true) ? (($policy->tax_calculation_mode ?? 'statutory') === 'statutory' ? 'URA Progressive' : number_format($policy->tax_rate_percent, 2) . '% Flat') : 'OFF' }}</strong></div>
                    <div><span style="color: var(--text-muted);">NSSF (Emp / Empr):</span> <strong>{{ number_format($policy->social_security_employee_percent, 1) }}% / {{ number_format($policy->social_security_employer_percent, 1) }}%</strong></div>
                @endif
                <div><span style="color: var(--text-muted);">OT Multiplier:</span> <strong>{{ number_format($policy->overtime_multiplier, 2) }}x</strong></div>
                <div><span style="color: var(--text-muted);">Default Method:</span> <strong>{{ strtoupper(str_replace('_', ' ', $policy->default_payment_method)) }}</strong></div>
                @if($canConfigureOrApprove)
                    <div style="grid-column: span 2; padding-top: 0.5rem; border-top: 1px solid var(--card-border); display: flex; justify-content: space-between; align-items: center; gap: 0.5rem; flex-wrap: wrap;">
                        <small style="color: var(--text-muted); font-size: 0.74rem;">Currency &amp; country are locked; toggle statutory rules or override flat % per pay run.</small>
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
                                @if($run->isLocked())
                                    <div style="font-size: 0.7rem; margin-top: 0.25rem; font-weight: 700; color: {{ $run->isPaid() ? '#10b981' : '#f59e0b' }};">
                                        {{ $run->isPaid() ? 'SALARIES PAID' : 'SALARIES PAYABLE' }}
                                    </div>
                                @endif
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
            <form id="payroll-profile-form" action="{{ route('payroll.profiles.store') }}" method="POST"
                  data-confirm-title="Save Employee Pay Profile?"
                  data-confirm="Save this employee's salary structure and payment details?"
                  data-confirm-ok="Okay, Save"
                  data-confirm-tone="success"
                  class="panel-body" style="display: flex; flex-direction: column; gap: 0.9rem;">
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
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="prof_adjustment_reason" style="font-size: 0.78rem;">Salary Adjustment Reason (Optional)</label>
                    <input class="form-input" type="text" id="prof_adjustment_reason" name="salary_adjustment_reason" placeholder="e.g. Annual increment, promotion, or role change (logged in audit)">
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
                            @if($canConfigureOrApprove)
                            <th>Action</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($profiles as $prof)
                            <tr>
                                <td style="font-weight: 700;">
                                    <a href="{{ route('users.show', $prof->user_id) }}" style="color: var(--primary); text-decoration: none;">
                                        {{ $prof->user?->name ?? 'Staff #' . $prof->user_id }}
                                    </a>
                                </td>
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
                                @if($canConfigureOrApprove)
                                <td>
                                    <button type="button"
                                            class="btn-secondary"
                                            style="padding: 0.25rem 0.55rem; font-size: 0.76rem; cursor: pointer;"
                                            onclick='fillPayrollProfileForm(@json($prof))'>
                                        Edit / Adjust
                                    </button>
                                </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $canConfigureOrApprove ? 6 : 5 }}" style="text-align: center; color: var(--text-muted); padding: 1.5rem;">No employee payroll profiles configured yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

{{-- TAB 2B: SALARY ADVANCES --}}
<div id="tab-advances" class="payroll-tab-pane" style="display: none;">
    <div class="grid-2" style="align-items: start;">
        @if($canConfigureOrApprove)
        <div class="glass-panel">
            <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
                <h2 style="font-size: 1.15rem; font-weight: 700;">Issue &amp; Document Salary Advance</h2>
                <p style="color: var(--text-muted); font-size: 0.84rem; margin-top: 0.2rem;">
                    Records an advance paid to staff, updates Cash on Hand &amp; Staff Advances Receivable on the Balance Sheet, and auto-deducts it in the next pay run.
                </p>
            </div>
            <form action="{{ route('payroll.advances.store') }}" method="POST"
                  data-confirm-title="Record Salary Advance?"
                  data-confirm="Confirm issuing and documenting this salary advance? It will reduce Cash on Hand and be recovered in the next payroll run."
                  data-confirm-ok="Okay, Record Advance"
                  data-confirm-tone="primary"
                  class="panel-body" style="display: flex; flex-direction: column; gap: 0.85rem;">
                @csrf
                <div class="grid-2">
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" for="adv_user_id">Staff Member *</label>
                        <select class="form-input" id="adv_user_id" name="user_id" required>
                            <option value="">-- Select Staff --</option>
                            @foreach($staffUsers as $staff)
                                <option value="{{ $staff->id }}">{{ $staff->name }} ({{ strtoupper($staff->role) }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" for="adv_branch_id">Branch</label>
                        <select class="form-input" id="adv_branch_id" name="branch_id">
                            <option value="">Default Branch</option>
                            @foreach($branches as $b)
                                <option value="{{ $b->id }}">{{ $b->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="grid-2">
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" for="adv_amount">Advance Amount *</label>
                        <input class="form-input" type="number" step="0.01" min="0.01" id="adv_amount" name="amount" required placeholder="0.00">
                    </div>
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" for="adv_date">Advance Date *</label>
                        <input class="form-input" type="date" id="adv_date" name="advance_date" required value="{{ now()->toDateString() }}">
                    </div>
                </div>
                <div class="grid-2">
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" for="adv_method">Disbursement Method *</label>
                        <select class="form-input" id="adv_method" name="payment_method" required>
                            <option value="cash">Cash</option>
                            <option value="mobile_money">Mobile Money</option>
                            <option value="bank_transfer">Bank Transfer</option>
                            <option value="cheque">Cheque</option>
                        </select>
                    </div>
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" for="adv_reference">Voucher / Txn Reference</label>
                        <input class="form-input" type="text" id="adv_reference" name="reference" placeholder="Receipt #, MoMo ID, or Cheque #">
                    </div>
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="adv_reason">Reason / Documentation Notes</label>
                    <input class="form-input" type="text" id="adv_reason" name="reason" placeholder="e.g. Medical emergency, school fees, mid-month draw">
                </div>
                <button type="submit" class="btn-primary" style="width: auto; align-self: flex-start;">Record Salary Advance</button>
            </form>
        </div>
        @endif

        <div class="glass-panel" style="overflow: hidden;">
            <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
                <h2 style="font-size: 1.15rem; font-weight: 700;">Salary Advances Ledger</h2>
            </div>
            <div class="custom-table-container" style="overflow-x: auto;">
                <table class="custom-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Employee</th>
                            <th>Method &amp; Ref</th>
                            <th>Reason</th>
                            <th>Amount</th>
                            <th>Status</th>
                            @if($canConfigureOrApprove)
                            <th>Action</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($advances as $adv)
                            <tr>
                                <td>{{ $adv->advance_date?->format('Y-m-d') }}</td>
                                <td style="font-weight: 700;">{{ $adv->user?->name ?? 'Staff #' . $adv->user_id }}</td>
                                <td style="font-size: 0.8rem;">
                                    <strong>{{ strtoupper(str_replace('_', ' ', $adv->payment_method)) }}</strong>
                                    @if($adv->reference)
                                        <br><span style="color: var(--text-muted);">{{ $adv->reference }}</span>
                                    @endif
                                </td>
                                <td style="font-size: 0.8rem; color: var(--text-muted);">{{ $adv->reason ?: '-' }}</td>
                                <td style="font-weight: 700;">{{ number_format($adv->amount, 2) }}</td>
                                <td>
                                    @if($adv->status === 'recovered')
                                        <span class="badge badge-received">RECOVERED {{ $adv->payrollRun ? '(' . $adv->payrollRun->run_number . ')' : '' }}</span>
                                    @elseif($adv->status === 'cancelled')
                                        <span class="badge badge-cancelled">CANCELLED</span>
                                    @else
                                        <span class="badge" style="background: rgba(245, 158, 11, 0.16); color: var(--accent-amber);">PENDING RECOVERY</span>
                                    @endif
                                </td>
                                @if($canConfigureOrApprove)
                                <td>
                                    @if($adv->status === 'pending')
                                        <form action="{{ route('payroll.advances.cancel', $adv) }}" method="POST" style="display: inline;"
                                              data-confirm-title="Cancel Salary Advance?"
                                              data-confirm="Cancel this pending salary advance? It will no longer be deducted from the next pay run."
                                              data-confirm-ok="Cancel Advance"
                                              data-confirm-tone="danger">
                                            @csrf
                                            <button type="submit" class="btn-secondary" style="padding: 0.25rem 0.5rem; font-size: 0.74rem; color: #fca5a5; cursor: pointer;">Cancel</button>
                                        </form>
                                    @else
                                        <span style="color: var(--text-muted); font-size: 0.78rem;">-</span>
                                    @endif
                                </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $canConfigureOrApprove ? 7 : 6 }}" style="text-align: center; color: var(--text-muted); padding: 1.5rem;">No salary advances recorded yet.</td>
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
        <form action="{{ route('payroll.policy.update') }}" method="POST"
              data-confirm-title="Save Payroll Policy Rules?"
              data-confirm="Apply these tax and statutory rules to future payroll runs? Approved historical runs stay frozen."
              data-confirm-ok="Okay, Save Rules"
              data-confirm-tone="primary"
              class="panel-body" style="display: flex; flex-direction: column; gap: 1rem;">
            @csrf
            <input type="hidden" name="has_statutory_toggles" value="1">
            <div class="grid-2" style="grid-template-columns: 1fr 1fr 1fr; gap: 0.75rem;">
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
                <div class="form-group" style="margin: 0;">
                    <label class="form-label">Tax Calculation Mode *</label>
                    <select class="form-input" name="tax_calculation_mode" {{ !$canConfigureOrApprove ? 'disabled' : '' }}>
                        <option value="statutory" {{ ($policy->tax_calculation_mode ?? 'statutory') === 'statutory' ? 'selected' : '' }}>
                            {{ $jurisdiction['name'] }} Statutory ({{ $jurisdiction['tax_authority'] }})
                        </option>
                        <option value="flat" {{ ($policy->tax_calculation_mode ?? 'statutory') === 'flat' ? 'selected' : '' }}>
                            Custom Flat %
                        </option>
                    </select>
                </div>
            </div>
            <div style="display: flex; gap: 1rem; flex-wrap: wrap; font-size: 0.84rem; padding: 0.65rem 0.85rem; border-radius: 8px; border: 1px solid var(--card-border);">
                <label style="display: inline-flex; gap: 0.35rem; align-items: center;">
                    <input type="checkbox" name="apply_paye" value="1" {{ ($policy->apply_paye ?? true) ? 'checked' : '' }} {{ !$canConfigureOrApprove ? 'disabled' : '' }}> Enable PAYE Income Tax
                </label>
                <label style="display: inline-flex; gap: 0.35rem; align-items: center;">
                    <input type="checkbox" name="apply_nssf" value="1" {{ ($policy->apply_nssf ?? true) ? 'checked' : '' }} {{ !$canConfigureOrApprove ? 'disabled' : '' }}> Enable NSSF / Social Security
                </label>
                @if($isKenya)
                    <label style="display: inline-flex; gap: 0.35rem; align-items: center;">
                        <input type="checkbox" name="apply_shif" value="1" {{ ($policy->apply_shif ?? true) ? 'checked' : '' }} {{ !$canConfigureOrApprove ? 'disabled' : '' }}> Enable SHIF (Kenya)
                    </label>
                    <label style="display: inline-flex; gap: 0.35rem; align-items: center;">
                        <input type="checkbox" name="apply_housing_levy" value="1" {{ ($policy->apply_housing_levy ?? true) ? 'checked' : '' }} {{ !$canConfigureOrApprove ? 'disabled' : '' }}> Enable Affordable Housing Levy (Kenya)
                    </label>
                @endif
            </div>
            <div class="grid-2" style="grid-template-columns: 1fr 1fr 1fr; gap: 0.75rem;">
                <div class="form-group" style="margin: 0;">
                    <label class="form-label">Currency Code (Locked)</label>
                    <input class="form-input" type="text" name="currency_code" value="{{ $policy->currency_code }}" readonly style="opacity: 0.85; cursor: not-allowed;">
                    <small style="color: var(--text-muted); font-size: 0.72rem;">Locked to {{ $jurisdiction['name'] }} at registration.</small>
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
                    <label class="form-label">Flat Income Tax (PAYE) % *</label>
                    <input class="form-input" type="number" step="0.01" name="tax_rate_percent" value="{{ $policy->tax_rate_percent }}" required {{ !$canConfigureOrApprove ? 'readonly' : '' }}>
                    <small style="color: var(--text-muted); font-size: 0.72rem;">Used when Tax Mode = Custom Flat %. Set to 0 to disable.</small>
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label">Tax-Exempt Threshold *</label>
                    <input class="form-input" type="number" step="0.01" name="tax_exempt_threshold" value="{{ $policy->tax_exempt_threshold }}" required {{ !$canConfigureOrApprove ? 'readonly' : '' }}>
                    <small style="color: var(--text-muted); font-size: 0.72rem;">Flat-mode tax-free band before PAYE applies.</small>
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label">Late Penalty / Day *</label>
                    <input class="form-input" type="number" step="0.01" name="late_penalty_amount" value="{{ $policy->late_penalty_amount }}" required {{ !$canConfigureOrApprove ? 'readonly' : '' }}>
                    <small style="color: var(--text-muted); font-size: 0.72rem;">Earnings adjustment charged per late attendance day.</small>
                </div>
            </div>
            <div class="grid-2" style="grid-template-columns: 1fr 1fr 1fr; gap: 0.75rem;">
                <div class="form-group" style="margin: 0;">
                    <label class="form-label">Employee NSSF / SS % *</label>
                    <input class="form-input" type="number" step="0.01" name="social_security_employee_percent" value="{{ $policy->social_security_employee_percent }}" required {{ !$canConfigureOrApprove ? 'readonly' : '' }}>
                    <small style="color: var(--text-muted); font-size: 0.72rem;">Employee statutory pension % withheld from pay.</small>
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label">Employer NSSF / SS % *</label>
                    <input class="form-input" type="number" step="0.01" name="social_security_employer_percent" value="{{ $policy->social_security_employer_percent }}" required {{ !$canConfigureOrApprove ? 'readonly' : '' }}>
                    <small style="color: var(--text-muted); font-size: 0.72rem;">Company statutory contribution (logged on journal).</small>
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label">Pay Spike Anomaly Alert % *</label>
                    <input class="form-input" type="number" step="0.5" name="anomaly_spike_percent" value="{{ $policy->anomaly_spike_percent }}" required {{ !$canConfigureOrApprove ? 'readonly' : '' }}>
                    <small style="color: var(--text-muted); font-size: 0.72rem;">Flags employees whose pay jumps by more than this %.</small>
                </div>
            </div>
            @if($isKenya)
            <div style="border-top: 1px dashed var(--card-border); padding-top: 0.75rem;">
                <h3 style="font-size: 0.92rem; font-weight: 700; margin-bottom: 0.5rem;">Kenya Statutory Parameters (KRA / NSSF Tier I &amp; II / SHIF / Housing Levy)</h3>
                <div class="grid-2" style="grid-template-columns: repeat(3, 1fr); gap: 0.75rem;">
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label">Personal Relief ({{ $policy->currency_code }})</label>
                        <input class="form-input" type="number" step="0.01" min="0" name="personal_relief_amount" value="{{ $policy->personal_relief_amount ?? 2400 }}" {{ !$canConfigureOrApprove ? 'readonly' : '' }}>
                    </div>
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label">SHIF Rate %</label>
                        <input class="form-input" type="number" step="0.01" min="0" name="shif_rate_percent" value="{{ $policy->shif_rate_percent ?? 2.75 }}" {{ !$canConfigureOrApprove ? 'readonly' : '' }}>
                    </div>
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label">SHIF Min ({{ $policy->currency_code }})</label>
                        <input class="form-input" type="number" step="0.01" min="0" name="shif_min_amount" value="{{ $policy->shif_min_amount ?? 300 }}" {{ !$canConfigureOrApprove ? 'readonly' : '' }}>
                    </div>
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label">Housing Levy %</label>
                        <input class="form-input" type="number" step="0.01" min="0" name="housing_levy_percent" value="{{ $policy->housing_levy_percent ?? 1.50 }}" {{ !$canConfigureOrApprove ? 'readonly' : '' }}>
                    </div>
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label">NSSF Tier I Cap ({{ $policy->currency_code }})</label>
                        <input class="form-input" type="number" step="0.01" min="0" name="nssf_tier1_limit" value="{{ $policy->nssf_tier1_limit ?? 9000 }}" {{ !$canConfigureOrApprove ? 'readonly' : '' }}>
                    </div>
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label">NSSF Tier II Cap ({{ $policy->currency_code }})</label>
                        <input class="form-input" type="number" step="0.01" min="0" name="nssf_tier2_limit" value="{{ $policy->nssf_tier2_limit ?? 108000 }}" {{ !$canConfigureOrApprove ? 'readonly' : '' }}>
                    </div>
                </div>
            </div>
            @else
            <div style="border-radius: 8px; padding: 0.7rem 0.9rem; background: rgba(59,130,246,0.08); border: 1px solid rgba(59,130,246,0.22); font-size: 0.8rem; color: var(--text-muted);">
                <strong>{{ $jurisdiction['name'] }} Statutory Schedule:</strong> {{ $jurisdiction['payroll_summary'] }}. Choose <em>{{ $jurisdiction['name'] }} Statutory</em> above for progressive statutory brackets, or switch to <em>Custom Flat %</em> to apply your flat tax rate.
            </div>
            @endif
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

    window.fillPayrollProfileForm = (prof) => {
        const form = document.getElementById('payroll-profile-form');
        if (!form || !prof) return;
        const setVal = (name, val) => {
            const el = form.querySelector(`[name="${name}"]`);
            if (!el) return;
            if (el.type === 'checkbox') {
                el.checked = Boolean(val);
            } else {
                el.value = val ?? '';
            }
        };
        setVal('user_id', prof.user_id);
        setVal('branch_id', prof.branch_id ?? '');
        setVal('pay_type', prof.pay_type || 'salaried');
        setVal('base_salary', prof.base_salary ?? 0);
        setVal('hourly_rate', prof.hourly_rate ?? 0);
        setVal('commission_rate_percent', prof.commission_rate_percent ?? 0);
        setVal('payment_method', prof.payment_method || 'mobile_money');
        setVal('mobile_money_provider', prof.mobile_money_provider ?? '');
        setVal('mobile_money_number', prof.mobile_money_number ?? '');
        setVal('bank_name', prof.bank_name ?? '');
        setVal('bank_account_number', prof.bank_account_number ?? '');
        setVal('tax_id', prof.tax_id ?? '');
        setVal('annual_leave_days', prof.annual_leave_days ?? 21);
        setVal('leave_balance_days', prof.leave_balance_days ?? 21);
        setVal('default_pretax_deduction', prof.default_pretax_deduction ?? 0);
        setVal('default_posttax_deduction', prof.default_posttax_deduction ?? 0);
        setVal('is_active', prof.is_active !== false);
        setVal('salary_adjustment_reason', '');
        form.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };
});
</script>
@endsection
