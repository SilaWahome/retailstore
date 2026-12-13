@extends('layouts.app')

@section('title', "Pay Run {$run->run_number}")

@section('content')
@php
    $snapshot = $run->policy_snapshot ?? [];
    $countryCode = strtoupper((string) ($run->country_code ?? $snapshot['country_code'] ?? 'UG'));
    $isKenya = $countryCode === 'KE';
    $jurisdiction = $jurisdiction ?? \App\Support\PayrollJurisdiction::get($countryCode);
@endphp
<div class="page-header">
    <div>
        <h1 class="page-title">Pay Run {{ $run->run_number }} ({{ strtoupper($run->status) }})</h1>
        <p style="color: var(--text-muted); font-size: 0.88rem; margin-top: 0.25rem;">
            {{ $jurisdiction['name'] }} ({{ $run->currency_code }}) &bull; Mode: <strong>{{ strtoupper($snapshot['tax_calculation_mode'] ?? 'statutory') }}</strong> &bull;
            Period: {{ $run->period_start->format('Y-m-d') }} to {{ $run->period_end->format('Y-m-d') }} &bull; Pay Date: {{ $run->pay_date->format('Y-m-d') }}
            @if($run->isLocked())
                &bull; <strong style="color: #10b981;">Locked Snapshot</strong>
            @endif
            @if($run->isPaid())
                &bull; <strong style="color: #10b981;">Salaries Paid ({{ $run->paid_at->format('Y-m-d') }})</strong>
            @elseif($run->isLocked())
                &bull; <strong style="color: #f59e0b;">Salaries Payable</strong>
            @endif
            @if($run->isStatutoryPaid())
                &bull; <strong style="color: #10b981;">PAYE/NSSF Remitted</strong>
            @elseif($run->isLocked() && $run->statutoryLiabilityTotal() > 0)
                &bull; <strong style="color: #ef4444;">Statutory Payable</strong>
            @endif
        </p>
    </div>
    <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
        <a href="{{ route('payroll.index') }}" class="btn-secondary" style="text-decoration: none; font-size: 0.82rem;">&larr; All Runs</a>
        <a href="{{ route('payroll.runs.export_payroll', $run) }}" class="btn-secondary" style="text-decoration: none; font-size: 0.82rem;">Export Payroll Sheet (CSV)</a>
        <a href="{{ route('payroll.runs.export_tax', $run) }}" class="btn-secondary" style="text-decoration: none; font-size: 0.82rem;">Export Tax CSV</a>
        @if($run->journalEntries->count())
            <a href="{{ route('payroll.runs.export_journal', $run) }}" class="btn-secondary" style="text-decoration: none; font-size: 0.82rem;">Export GL Journal CSV</a>
        @endif
        @if($canApproveOrConfigure && !$run->isLocked())
            <form action="{{ route('payroll.runs.approve', $run) }}" method="POST"
                  data-confirm-title="Approve & Lock Pay Run?"
                  data-confirm="Locking freezes all historical payslips for this run. Continue?"
                  data-confirm-ok="Okay, Approve & Lock"
                  data-confirm-tone="warning"
                  style="margin: 0;">
                @csrf
                <button type="submit" class="btn-primary" style="cursor: pointer;">Approve &amp; Lock Run</button>
            </form>
        @elseif($canApproveOrConfigure && $run->status === 'approved')
            <form action="{{ route('payroll.runs.journal', $run) }}" method="POST"
                  data-confirm-title="Post Disbursement Journal?"
                  data-confirm="Post balanced double-entry journal lines for this pay run? No live money will be disbursed."
                  data-confirm-ok="Okay, Post Journal"
                  data-confirm-tone="success"
                  style="margin: 0;">
                @csrf
                <button type="submit" class="btn-primary" style="cursor: pointer;">Post Disbursement Journal</button>
            </form>
        @endif
        @if($canApproveOrConfigure && $run->isLocked() && !$run->isPaid())
            <form action="{{ route('payroll.runs.mark_paid', $run) }}" method="POST"
                  data-confirm-title="Mark Salaries Paid / Disbursed?"
                  data-confirm="Confirm that net salaries ({{ $run->currency_code }} {{ number_format($run->total_net, 2) }}) have been disbursed to staff. This deducts from Cash on Hand and clears Salaries Payable on the Balance Sheet."
                  data-confirm-ok="Yes, Mark Salaries Paid"
                  data-confirm-tone="success"
                  style="margin: 0;">
                @csrf
                <button type="submit" class="btn-primary" style="cursor: pointer; background: linear-gradient(135deg, #10b981 0%, #059669 100%);">Mark Salaries Paid</button>
            </form>
        @endif
        @if($canApproveOrConfigure && $run->isLocked() && !$run->isStatutoryPaid() && $run->statutoryLiabilityTotal() > 0)
            <form action="{{ route('payroll.runs.mark_statutory_paid', $run) }}" method="POST"
                  data-confirm-title="Mark PAYE / NSSF Remitted?"
                  data-confirm="Confirm that statutory deductions ({{ $run->currency_code }} {{ number_format($run->statutoryLiabilityTotal(), 2) }}) have been remitted. This deducts from Cash on Hand and clears Payroll Statutory Payable."
                  data-confirm-ok="Yes, Mark Remitted"
                  data-confirm-tone="primary"
                  style="margin: 0;">
                @csrf
                <button type="submit" class="btn-secondary" style="cursor: pointer; border-color: rgba(16, 185, 129, 0.4); color: #10b981;">Mark PAYE/NSSF Remitted</button>
            </form>
        @endif
    </div>
</div>

<div class="grid-2" style="grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 1rem; margin-bottom: 1.5rem;">
    <div class="glass-panel panel-body">
        <div style="font-size: 0.78rem; color: var(--text-muted);">Total Gross Earnings</div>
        <div style="font-size: 1.25rem; font-weight: 800;">{{ $run->currency_code }} {{ number_format($run->total_gross, 2) }}</div>
    </div>
    <div class="glass-panel panel-body">
        <div style="font-size: 0.78rem; color: var(--text-muted);">PAYE Tax Payable</div>
        <div style="font-size: 1.25rem; font-weight: 800; color: #ef4444;">{{ $run->currency_code }} {{ number_format($run->total_tax, 2) }}</div>
    </div>
    <div class="glass-panel panel-body">
        <div style="font-size: 0.78rem; color: var(--text-muted);">NSSF / SS (Emp + Empr)</div>
        <div style="font-size: 1.25rem; font-weight: 800;">{{ $run->currency_code }} {{ number_format($run->total_social_security_employee + $run->total_social_security_employer, 2) }}</div>
    </div>
    @if($isKenya)
    <div class="glass-panel panel-body">
        <div style="font-size: 0.78rem; color: var(--text-muted);">SHIF &amp; Housing Levy</div>
        <div style="font-size: 1.05rem; font-weight: 800;">
            SHIF: {{ number_format($run->total_shif ?? 0, 2) }}<br>
            <span style="font-size: 0.82rem; color: var(--text-muted);">AHL (Emp+Empr): {{ number_format(($run->total_housing_levy_employee ?? 0) + ($run->total_housing_levy_employer ?? 0), 2) }}</span>
        </div>
    </div>
    @endif
    <div class="glass-panel panel-body">
        <div style="font-size: 0.78rem; color: var(--text-muted);">Total Net Payable (Journal)</div>
        <div style="font-size: 1.25rem; font-weight: 800; color: #10b981;">{{ $run->currency_code }} {{ number_format($run->total_net, 2) }}</div>
    </div>
</div>

@if($canApproveOrConfigure && !$run->isLocked())
    <div class="glass-panel" style="margin-bottom: 1.5rem;">
        <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
            <h2 style="font-size: 1.05rem; font-weight: 700;">Adjust Tax &amp; Statutory Rates for This Run</h2>
            <p style="color: var(--text-muted); font-size: 0.82rem; margin-top: 0.2rem;">
                Switch between {{ $jurisdiction['name'] }} statutory brackets or custom flat rates, toggle individual statutory deductions, and recalculate every employee on this run.
            </p>
        </div>
        <form action="{{ route('payroll.runs.rates', $run) }}" method="POST"
              data-confirm-title="Recalculate Pay Run Rates?"
              data-confirm="Update the tax and statutory settings for this draft run and recalculate every employee?"
              data-confirm-ok="Okay, Recalculate"
              data-confirm-tone="primary"
              class="panel-body" style="display: flex; flex-direction: column; gap: 0.85rem;">
            @csrf
            <input type="hidden" name="has_statutory_toggles" value="1">
            <div style="display: flex; gap: 1rem; flex-wrap: wrap; align-items: center;">
                <div class="form-group" style="margin: 0; min-width: 220px;">
                    <label class="form-label" for="run_rate_mode" style="font-size: 0.78rem;">Calculation Mode</label>
                    <select class="form-input" id="run_rate_mode" name="tax_calculation_mode">
                        <option value="statutory" {{ ($snapshot['tax_calculation_mode'] ?? 'statutory') === 'statutory' ? 'selected' : '' }}>{{ $jurisdiction['name'] }} Statutory ({{ $jurisdiction['tax_authority'] }})</option>
                        <option value="flat" {{ ($snapshot['tax_calculation_mode'] ?? 'statutory') === 'flat' ? 'selected' : '' }}>Custom Flat %</option>
                    </select>
                </div>
                <label style="font-size: 0.82rem; display: inline-flex; gap: 0.35rem; align-items: center; padding-top: 1rem;">
                    <input type="checkbox" name="apply_paye" value="1" {{ ($snapshot['apply_paye'] ?? true) ? 'checked' : '' }}> Apply PAYE
                </label>
                <label style="font-size: 0.82rem; display: inline-flex; gap: 0.35rem; align-items: center; padding-top: 1rem;">
                    <input type="checkbox" name="apply_nssf" value="1" {{ ($snapshot['apply_nssf'] ?? true) ? 'checked' : '' }}> Apply NSSF / SS
                </label>
                @if($isKenya)
                    <label style="font-size: 0.82rem; display: inline-flex; gap: 0.35rem; align-items: center; padding-top: 1rem;">
                        <input type="checkbox" name="apply_shif" value="1" {{ ($snapshot['apply_shif'] ?? true) ? 'checked' : '' }}> Apply SHIF
                    </label>
                    <label style="font-size: 0.82rem; display: inline-flex; gap: 0.35rem; align-items: center; padding-top: 1rem;">
                        <input type="checkbox" name="apply_housing_levy" value="1" {{ ($snapshot['apply_housing_levy'] ?? true) ? 'checked' : '' }}> Apply Housing Levy
                    </label>
                @endif
            </div>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 0.75rem; align-items: end;">
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="run_rate_tax" style="font-size: 0.78rem;">Flat Income Tax (PAYE) %</label>
                    <input class="form-input" type="number" step="0.01" min="0" max="100" id="run_rate_tax" name="tax_rate_percent" value="{{ old('tax_rate_percent', $snapshot['tax_rate_percent'] ?? 10) }}">
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="run_rate_threshold" style="font-size: 0.78rem;">Tax-Exempt Threshold</label>
                    <input class="form-input" type="number" step="0.01" min="0" id="run_rate_threshold" name="tax_exempt_threshold" value="{{ old('tax_exempt_threshold', $snapshot['tax_exempt_threshold'] ?? 0) }}">
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="run_rate_ss_emp" style="font-size: 0.78rem;">Employee NSSF/SS %</label>
                    <input class="form-input" type="number" step="0.01" min="0" max="50" id="run_rate_ss_emp" name="social_security_employee_percent" value="{{ old('social_security_employee_percent', $snapshot['social_security_employee_percent'] ?? 5) }}">
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="run_rate_ss_empr" style="font-size: 0.78rem;">Employer NSSF/SS %</label>
                    <input class="form-input" type="number" step="0.01" min="0" max="50" id="run_rate_ss_empr" name="social_security_employer_percent" value="{{ old('social_security_employer_percent', $snapshot['social_security_employer_percent'] ?? 10) }}">
                </div>
                @if($isKenya)
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" for="run_rate_relief" style="font-size: 0.78rem;">Personal Relief</label>
                        <input class="form-input" type="number" step="0.01" min="0" id="run_rate_relief" name="personal_relief_amount" value="{{ old('personal_relief_amount', $snapshot['personal_relief_amount'] ?? 2400) }}">
                    </div>
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" for="run_rate_shif" style="font-size: 0.78rem;">SHIF %</label>
                        <input class="form-input" type="number" step="0.01" min="0" max="50" id="run_rate_shif" name="shif_rate_percent" value="{{ old('shif_rate_percent', $snapshot['shif_rate_percent'] ?? 2.75) }}">
                    </div>
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" for="run_rate_ahl" style="font-size: 0.78rem;">Housing Levy %</label>
                        <input class="form-input" type="number" step="0.01" min="0" max="50" id="run_rate_ahl" name="housing_levy_percent" value="{{ old('housing_levy_percent', $snapshot['housing_levy_percent'] ?? 1.50) }}">
                    </div>
                @endif
                <button type="submit" class="btn-primary" style="cursor: pointer; white-space: nowrap;">Update Rates &amp; Recalculate Run</button>
            </div>
        </form>
    </div>
@else
    <div class="glass-panel panel-body" style="margin-bottom: 1.5rem; font-size: 0.82rem; color: var(--text-muted); display: flex; gap: 1rem; flex-wrap: wrap;">
        <span><strong>Run Snapshot ({{ $jurisdiction['name'] }}):</strong></span>
        <span>Mode: <strong>{{ strtoupper($snapshot['tax_calculation_mode'] ?? 'statutory') }}</strong></span>
        <span>PAYE: <strong>{{ ($snapshot['apply_paye'] ?? true) ? (($snapshot['tax_calculation_mode'] ?? 'statutory') === 'statutory' ? $jurisdiction['tax_authority'] . ' Brackets' : number_format($snapshot['tax_rate_percent'] ?? 0, 2) . '%') : 'OFF' }}</strong></span>
        <span>NSSF/SS: <strong>{{ ($snapshot['apply_nssf'] ?? true) ? ($isKenya ? 'Tier I & II (' . number_format($snapshot['nssf_rate_percent'] ?? 6, 1) . '%)' : number_format($snapshot['social_security_employee_percent'] ?? 5, 1) . '% / ' . number_format($snapshot['social_security_employer_percent'] ?? 10, 1) . '%') : 'OFF' }}</strong></span>
        @if($isKenya)
            <span>SHIF: <strong>{{ ($snapshot['apply_shif'] ?? true) ? number_format($snapshot['shif_rate_percent'] ?? 2.75, 2) . '%' : 'OFF' }}</strong></span>
            <span>Housing Levy: <strong>{{ ($snapshot['apply_housing_levy'] ?? true) ? number_format($snapshot['housing_levy_percent'] ?? 1.50, 2) . '%' : 'OFF' }}</strong></span>
        @endif
    </div>
@endif

<details class="glass-panel" style="margin-bottom: 1.5rem;">
    <summary class="panel-body" style="cursor: pointer; font-weight: 700; font-size: 0.92rem; list-style: none; display: flex; justify-content: space-between; align-items: center;">
        <span>What Do These Columns Mean? (Payroll Worksheet Guide)</span>
        <span style="font-size: 0.78rem; color: var(--text-muted); font-weight: 500;">Click to expand / collapse</span>
    </summary>
    <div class="panel-body" style="border-top: 1px solid var(--card-border); display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 0.8rem; font-size: 0.81rem; line-height: 1.45;">
        <div><strong>Hrs / OT Hrs:</strong> Regular hours worked in the period plus Overtime hours paid at the policy OT multiplier.</div>
        <div><strong>Unpaid d:</strong> Unpaid leave days deducted proportionally from base pay.</div>
        <div><strong>Bonus:</strong> Taxable extra reward added to Gross Pay (e.g. target or holiday bonus).</div>
        <div><strong>Reimb.:</strong> Non-taxable expense paybacks (e.g. transport or airtime) added straight to Net Pay.</div>
        <div><strong>Retro:</strong> Positive or negative correction carried forward from an earlier locked run.</div>
        <div><strong>Pre-Tax / Post-Tax:</strong> Pre-tax lowers taxable pay before PAYE (pension/insurance); Post-tax is deducted after tax (loans/advances).</div>
        <div><strong>Income Tax (PAYE) &amp; SS:</strong> Tax withheld above the tax-exempt threshold, plus Employee Social Security % deducted from pay.</div>
        <div><strong>Net &amp; YTD / Anomalies:</strong> Final take-home pay, cumulative Year-to-Date totals, and automatic alerts for unusual spikes or missing hours.</div>
    </div>
</details>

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
                                        <label style="font-size: 0.68rem;">Base Sal</label>
                                        <input class="form-input" type="number" step="0.01" min="0" name="base_salary" value="{{ (float) (($item->profile_snapshot ?? [])['base_salary'] ?? 0) }}" style="padding: 0.3rem; font-size: 0.76rem;">
                                    </div>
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
                                        <label style="font-size: 0.68rem;">Tax Allow.</label>
                                        <input class="form-input" type="number" step="0.01" min="0" name="taxable_allowances" value="{{ $item->taxable_allowances ?? 0 }}" style="padding: 0.3rem; font-size: 0.76rem;">
                                    </div>
                                    <div>
                                        <label style="font-size: 0.68rem;">Non-Tax Allw.</label>
                                        <input class="form-input" type="number" step="0.01" min="0" name="non_taxable_allowances" value="{{ $item->non_taxable_allowances ?? 0 }}" style="padding: 0.3rem; font-size: 0.76rem;">
                                    </div>
                                    <div>
                                        <label style="font-size: 0.68rem;">Absenteeism</label>
                                        <input class="form-input" type="number" step="0.01" min="0" name="absenteeism_deduction" value="{{ $item->absenteeism_deduction ?? 0 }}" style="padding: 0.3rem; font-size: 0.76rem;">
                                    </div>
                                    <div>
                                        <label style="font-size: 0.68rem;">Att. Irreg.</label>
                                        <input class="form-input" type="number" step="0.01" min="0" name="attendance_irregularity_deduction" value="{{ $item->attendance_irregularity_deduction ?? 0 }}" style="padding: 0.3rem; font-size: 0.76rem;">
                                    </div>
                                    <div>
                                        <label style="font-size: 0.68rem;">Early Out</label>
                                        <input class="form-input" type="number" step="0.01" min="0" name="early_checkout_deduction" value="{{ $item->early_checkout_deduction ?? 0 }}" style="padding: 0.3rem; font-size: 0.76rem;">
                                    </div>
                                    <div>
                                        <label style="font-size: 0.68rem;">Task Pen.</label>
                                        <input class="form-input" type="number" step="0.01" min="0" name="task_penalties" value="{{ $item->task_penalties ?? 0 }}" style="padding: 0.3rem; font-size: 0.76rem;">
                                    </div>
                                    <div>
                                        <label style="font-size: 0.68rem;">Adv.</label>
                                        <input class="form-input" type="number" step="0.01" min="0" name="salary_advances" value="{{ $item->salary_advances ?? 0 }}" style="padding: 0.3rem; font-size: 0.76rem;">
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
                            Allowances: {{ number_format(($item->taxable_allowances ?? 0) + ($item->non_taxable_allowances ?? 0), 2) }}<br>
                            OT: {{ number_format($item->overtime_pay, 2) }} | Comm: {{ number_format($item->commission_pay, 2) }}<br>
                            <strong>Gross: {{ number_format($item->gross_pay, 2) }}</strong>
                        </td>
                        <td style="font-size: 0.8rem;">
                            @if(($item->total_earnings_adjustments ?? 0) > 0)
                                Earn Adj: -{{ number_format($item->total_earnings_adjustments, 2) }}<br>
                            @endif
                            @if($isKenya)
                                NSSF T1/T2: {{ number_format($item->nssf_tier1 ?? 0, 2) }} / {{ number_format($item->nssf_tier2 ?? 0, 2) }}<br>
                                SHIF: {{ number_format($item->shif_deduction ?? 0, 2) }} | AHL: {{ number_format($item->housing_levy_employee ?? 0, 2) }}<br>
                            @else
                                NSSF/SS: {{ number_format($item->social_security_employee, 2) }}<br>
                            @endif
                            PAYE Tax: {{ number_format($item->income_tax, 2) }}
                            @if(($item->tax_relief ?? 0) > 0)
                                <span style="font-size: 0.7rem; color: var(--text-muted);">(Relief: {{ number_format($item->tax_relief, 2) }})</span>
                            @endif
                            <br>
                            Other/Adv: {{ number_format($item->pretax_deductions + $item->posttax_deductions + ($item->salary_advances ?? 0), 2) }}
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
