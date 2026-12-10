@extends('layouts.app')

@section('title', 'Pay Stub - ' . $item->employee_name)

@php
    $run = $item->payrollRun;
    $tenant = $run?->tenant;
    $branch = $run?->branch ?? $item->user?->branch;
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

    $premiseName = trim((string) ($tenant?->name ?? 'Store'));
    $legalName = trim((string) ($tenant?->business_name ?? ''));
    $showLegalName = $legalName !== '' && strcasecmp($legalName, $premiseName) !== 0;
    $address = trim((string) ($branch?->address ?: ($tenant?->location ?? '')));
    $phone = trim((string) ($branch?->phone ?: ($tenant?->phone ?? '')));
    $logoUrl = ($tenant && $tenant->logo) ? asset('storage/' . $tenant->logo) : null;
    $premiseInitial = strtoupper(substr($premiseName ?: 'S', 0, 1));
    $canViewRun = auth()->check() && in_array(auth()->user()->role, ['superadmin', 'admin', 'manager', 'accountant'], true);
@endphp

@section('styles')
<style>
    .payslip-sheet {
        max-width: 840px;
        margin: 0 auto 3rem auto;
        padding: 2rem;
    }

    .payslip-letterhead {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 1.25rem;
        flex-wrap: wrap;
        padding-bottom: 1.25rem;
        margin-bottom: 1.25rem;
        border-bottom: 2px solid var(--card-border);
    }

    .payslip-brand-block {
        display: flex;
        align-items: flex-start;
        gap: 1rem;
        flex: 1 1 320px;
    }

    .payslip-logo {
        width: 64px;
        height: 64px;
        object-fit: contain;
        border-radius: 10px;
        border: 1px solid var(--card-border);
        background: #ffffff;
        padding: 4px;
        flex-shrink: 0;
    }

    .payslip-logo-fallback {
        width: 64px;
        height: 64px;
        border-radius: 10px;
        background: var(--primary, #0f172a);
        color: #ffffff;
        font-size: 1.5rem;
        font-weight: 800;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .payslip-company-name {
        font-size: 1.3rem;
        font-weight: 800;
        letter-spacing: 0.02em;
        text-transform: uppercase;
        color: var(--text-main);
        margin: 0;
        line-height: 1.2;
    }

    .payslip-legal-name {
        font-size: 0.85rem;
        font-weight: 600;
        color: var(--text-main);
        margin-top: 0.2rem;
    }

    .payslip-letterhead-meta {
        font-size: 0.8rem;
        color: var(--text-muted);
        margin-top: 0.3rem;
        line-height: 1.45;
    }

    .payslip-doc-box {
        text-align: right;
        flex: 0 1 auto;
    }

    .payslip-doc-badge {
        display: inline-block;
        padding: 0.3rem 0.75rem;
        border-radius: 6px;
        background: rgba(16, 185, 129, 0.14);
        border: 1px solid rgba(16, 185, 129, 0.35);
        color: #10b981;
        font-size: 0.78rem;
        font-weight: 800;
        letter-spacing: 0.08em;
        text-transform: uppercase;
    }

    .payslip-doc-meta {
        margin-top: 0.45rem;
        font-size: 0.8rem;
        color: var(--text-muted);
        line-height: 1.5;
    }

    .payslip-meta-strip {
        display: flex;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 1rem;
        border-bottom: 1px solid var(--card-border);
        padding-bottom: 1rem;
        margin-bottom: 1.25rem;
    }

    .payslip-grid-2 {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 1.5rem;
        margin-bottom: 1.5rem;
    }

    .payslip-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 0.75rem;
        padding: 0.36rem 0;
        border-bottom: 1px solid var(--card-border);
        font-size: 0.84rem;
    }

    .payslip-net-banner {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 1rem 1.25rem;
        border-radius: 10px;
        background: rgba(16, 185, 129, 0.1);
        border: 1px solid rgba(16, 185, 129, 0.3);
        flex-wrap: wrap;
        gap: 0.75rem;
    }

    .payslip-signatures {
        margin-top: 1.5rem;
        padding-top: 1.1rem;
        border-top: 1px solid var(--card-border);
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 1.5rem;
        font-size: 0.8rem;
        color: var(--text-muted);
    }

    .payslip-sig-line {
        margin-top: 1.6rem;
        padding-top: 0.35rem;
        border-top: 1px dashed var(--card-border);
        font-weight: 600;
        color: var(--text-main);
    }

    .payslip-doc-footer {
        margin-top: 1rem;
        text-align: center;
        font-size: 0.72rem;
        color: var(--text-muted);
    }

    @media (max-width: 720px) {
        .payslip-grid-2,
        .payslip-signatures {
            grid-template-columns: 1fr;
        }
        .payslip-doc-box {
            text-align: left;
        }
    }

    @media print {
        @page {
            size: A4 portrait;
            margin: 12mm;
        }

        html,
        body {
            background: #ffffff !important;
            color: #0f172a !important;
            margin: 0 !important;
            padding: 0 !important;
            width: 100% !important;
            height: auto !important;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        .sidebar,
        .sidebar-backdrop,
        .app-topbar,
        .page-header,
        .no-print,
        .alert,
        .main-content > *:not(#payslip-document) {
            display: none !important;
        }

        .app-container,
        .main-content {
            display: block !important;
            width: 100% !important;
            max-width: 100% !important;
            margin: 0 !important;
            padding: 0 !important;
            min-height: 0 !important;
            background: #ffffff !important;
        }

        #payslip-document {
            display: block !important;
            width: 100% !important;
            max-width: 100% !important;
            margin: 0 !important;
            padding: 0 !important;
            border: none !important;
            border-radius: 0 !important;
            box-shadow: none !important;
            backdrop-filter: none !important;
            background: #ffffff !important;
            color: #0f172a !important;
            break-inside: avoid;
        }

        #payslip-document * {
            --text-main: #0f172a;
            --text-muted: #475569;
            --card-border: #cbd5e1;
        }

        .payslip-company-name,
        .payslip-legal-name,
        .payslip-sig-line,
        #payslip-document h3,
        #payslip-document strong {
            color: #0f172a !important;
        }

        .payslip-letterhead-meta,
        .payslip-doc-meta,
        .payslip-doc-footer,
        .payslip-signatures {
            color: #475569 !important;
        }

        .payslip-doc-badge {
            background: #ecfdf5 !important;
            color: #047857 !important;
            border-color: #6ee7b7 !important;
        }

        .payslip-net-banner {
            background: #ecfdf5 !important;
            border-color: #6ee7b7 !important;
        }

        .payslip-grid-2 {
            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
            gap: 1.25rem !important;
        }
    }
</style>
@endsection

@section('content')
<div class="page-header no-print">
    <div>
        <h1 class="page-title">Itemized Pay Stub &mdash; {{ $item->employee_name }}</h1>
        <p style="color: var(--text-muted); font-size: 0.88rem; margin-top: 0.25rem;">
            {{ $premiseName }} ({{ $jurisdiction['name'] }}) &bull; Run {{ $run?->run_number }} &bull; Pay Date {{ $run?->pay_date?->format('Y-m-d') }}
        </p>
    </div>
    <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
        @if($canViewRun && $run)
            <a href="{{ route('payroll.runs.show', $run) }}" class="btn-secondary" style="text-decoration: none;">&larr; Back to Pay Run</a>
        @else
            <a href="{{ route('payroll.my_payslips') }}" class="btn-secondary" style="text-decoration: none;">&larr; My Payslips</a>
        @endif
        <button type="button" onclick="printPayStubDocument()" class="btn-primary" style="cursor: pointer; width: auto;">Print Pay Stub</button>
    </div>
</div>

<div id="payslip-document" class="glass-panel payslip-sheet">
    {{-- Premise Logo & Official Letterhead --}}
    <div class="payslip-letterhead">
        <div class="payslip-brand-block">
            @if($logoUrl)
                <img src="{{ $logoUrl }}" alt="{{ $premiseName }} Logo" class="payslip-logo">
            @else
                <div class="payslip-logo-fallback" aria-hidden="true">{{ $premiseInitial }}</div>
            @endif
            <div>
                <h2 class="payslip-company-name">{{ $premiseName }}</h2>
                @if($showLegalName)
                    <div class="payslip-legal-name">{{ $legalName }}</div>
                @endif
                <div class="payslip-letterhead-meta">
                    @if($branch)
                        <div><strong>Premise / Branch:</strong> {{ $branch->name }}@if($branch->code) ({{ $branch->code }})@endif</div>
                    @endif
                    @if($address !== '')
                        <div><strong>Address:</strong> {{ $address }}</div>
                    @endif
                    @if($phone !== '')
                        <div><strong>Tel:</strong> {{ $phone }}</div>
                    @endif
                    <div><strong>Jurisdiction:</strong> {{ $jurisdiction['name'] }} &mdash; {{ $jurisdiction['tax_authority'] }} ({{ strtoupper($taxMode) }})</div>
                </div>
            </div>
        </div>

        <div class="payslip-doc-box">
            <span class="payslip-doc-badge">Official Pay Stub</span>
            <div class="payslip-doc-meta">
                <div><strong>Run #:</strong> {{ $run?->run_number ?? '-' }}</div>
                <div><strong>Pay Date:</strong> {{ $run?->pay_date?->format('Y-m-d') ?? '-' }}</div>
                <div><strong>Pay Period:</strong> {{ $run?->period_start?->format('Y-m-d') }} &rarr; {{ $run?->period_end?->format('Y-m-d') }}</div>
                <div><strong>Status:</strong> {{ strtoupper($run?->status ?? 'DRAFT') }}</div>
            </div>
        </div>
    </div>

    <div class="payslip-meta-strip">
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
            <div style="font-size: 0.78rem; color: var(--text-muted);">Currency</div>
            <strong>{{ $currency }}</strong>
            <div style="font-size: 0.82rem; color: var(--text-muted);">Printed: {{ now()->format('Y-m-d H:i') }} EAT</div>
        </div>
    </div>

    <div class="payslip-grid-2">
        {{-- 1. Earnings & Earnings Adjustments --}}
        <div>
            <h3 style="font-size: 0.95rem; font-weight: 700; margin-bottom: 0.55rem;">Earnings</h3>
            <div class="payslip-row"><span>Basic Pay ({{ $item->hours_worked }} hrs)</span><strong>{{ $currency }} {{ number_format($item->base_pay, 2) }}</strong></div>
            <div class="payslip-row"><span>Overtime ({{ $item->overtime_hours }} hrs)</span><strong>{{ $currency }} {{ number_format($item->overtime_pay, 2) }}</strong></div>
            <div class="payslip-row"><span>Taxable Allowances</span><strong>{{ $currency }} {{ number_format($item->taxable_allowances ?? 0, 2) }}</strong></div>
            <div class="payslip-row"><span>Non-Taxable Allowances &amp; Reimb.</span><strong>{{ $currency }} {{ number_format(($item->non_taxable_allowances ?? 0) + $item->reimbursements, 2) }}</strong></div>
            <div class="payslip-row"><span>Commissions &amp; Bonuses</span><strong>{{ $currency }} {{ number_format($item->commission_pay + $item->bonuses, 2) }}</strong></div>
            <div class="payslip-row"><span>Retro Adjustment</span><strong>{{ $currency }} {{ number_format($item->retro_adjustment, 2) }}</strong></div>
            <div class="payslip-row" style="border-top: 2px solid var(--card-border); margin-top: 0.4rem; padding-top: 0.5rem;">
                <strong>GROSS EARNINGS</strong>
                <strong>{{ $currency }} {{ number_format($item->gross_pay, 2) }}</strong>
            </div>

            <h3 style="font-size: 0.92rem; font-weight: 700; margin: 1.1rem 0 0.5rem 0;">Earnings Adjustments</h3>
            <div class="payslip-row"><span>Absenteeism</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->absenteeism_deduction ?? 0, 2) }}</strong></div>
            <div class="payslip-row"><span>Attendance Irregularities</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->attendance_irregularity_deduction ?? 0, 2) }}</strong></div>
            <div class="payslip-row"><span>Early Checkout</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->early_checkout_deduction ?? 0, 2) }}</strong></div>
            <div class="payslip-row"><span>Lateness ({{ $item->late_days }}d)</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->late_penalty, 2) }}</strong></div>
            <div class="payslip-row"><span>Unpaid Leave ({{ $item->unpaid_leave_days }}d)</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->unpaid_leave_deduction, 2) }}</strong></div>
            <div class="payslip-row"><span>Task Penalties</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->task_penalties ?? 0, 2) }}</strong></div>
            <div class="payslip-row" style="border-top: 1px solid var(--card-border); margin-top: 0.35rem; padding-top: 0.4rem;">
                <strong>Total Earnings Adjustments</strong>
                <strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->total_earnings_adjustments ?? 0, 2) }}</strong>
            </div>
        </div>

        {{-- 2. Pre-Tax Statutory, Tax Calculation, Post-Tax & Deduction Summary --}}
        <div>
            <h3 style="font-size: 0.95rem; font-weight: 700; margin-bottom: 0.55rem;">Pre-Tax &amp; Statutory Deductions</h3>
            @if($isKenya)
                <div class="payslip-row"><span>NSSF Tier I</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->nssf_tier1 ?? 0, 2) }}</strong></div>
                <div class="payslip-row"><span>NSSF Tier II</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->nssf_tier2 ?? 0, 2) }}</strong></div>
                <div class="payslip-row"><span>SHIF</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->shif_deduction ?? 0, 2) }}</strong></div>
                <div class="payslip-row"><span>Housing Levy (1.5%)</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->housing_levy_employee ?? 0, 2) }}</strong></div>
            @endif
            <div class="payslip-row"><span>Voluntary Pre-Tax Deductions</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->pretax_deductions, 2) }}</strong></div>
            <div class="payslip-row" style="border-top: 1px solid var(--card-border); margin-top: 0.35rem; padding-top: 0.4rem;">
                <strong>Taxable Income</strong>
                <strong>{{ $currency }} {{ number_format($item->taxable_income, 2) }}</strong>
            </div>

            <h3 style="font-size: 0.92rem; font-weight: 700; margin: 1rem 0 0.45rem 0;">Tax Calculation ({{ $jurisdiction['tax_authority'] }})</h3>
            <div class="payslip-row"><span>Gross Tax</span><strong>{{ $currency }} {{ number_format($item->gross_tax ?? $item->income_tax, 2) }}</strong></div>
            <div class="payslip-row"><span>Tax Relief</span><strong style="color: #10b981;">-{{ $currency }} {{ number_format($item->tax_relief ?? 0, 2) }}</strong></div>
            <div class="payslip-row"><span>Tax Payable (PAYE)</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->income_tax, 2) }}</strong></div>

            <h3 style="font-size: 0.92rem; font-weight: 700; margin: 1rem 0 0.45rem 0;">Post-Tax &amp; Deduction Summary</h3>
            @if(!$isKenya)
                <div class="payslip-row"><span>NSSF Employee ({{ number_format($snapshot['social_security_employee_percent'] ?? 5, 1) }}%)</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->social_security_employee, 2) }}</strong></div>
            @endif
            <div class="payslip-row"><span>Post-Tax / Loan Deductions</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->posttax_deductions, 2) }}</strong></div>
            <div class="payslip-row"><span>Salary Advances</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->salary_advances ?? 0, 2) }}</strong></div>
            <div class="payslip-row"><span>Employee Deductions Summary</span><strong style="color: #ef4444;">-{{ $currency }} {{ number_format($employeeDedSummary, 2) }}</strong></div>
            <div class="payslip-row" style="border-top: 2px solid var(--card-border); margin-top: 0.4rem; padding-top: 0.5rem;">
                <strong>TOTAL DEDUCTIONS</strong>
                <strong style="color: #ef4444;">-{{ $currency }} {{ number_format($item->total_deductions, 2) }}</strong>
            </div>
        </div>
    </div>

    <div class="payslip-net-banner">
        <div>
            <div style="font-size: 0.8rem; color: var(--text-muted);">NET PAY</div>
            <div style="font-size: 1.5rem; font-weight: 800; color: #059669;">{{ $currency }} {{ number_format($item->net_pay, 2) }}</div>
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

    <div style="margin-top: 1.35rem; padding-top: 1.1rem; border-top: 1px solid var(--card-border);">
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

    {{-- Official Employer & Employee Sign-Off --}}
    <div class="payslip-signatures">
        <div>
            <div>Authorized Employer / Payroll Officer ({{ $premiseName }})</div>
            <div class="payslip-sig-line">Signature &amp; Stamp / Date</div>
        </div>
        <div>
            <div>Employee Acknowledgment ({{ $item->employee_name }})</div>
            <div class="payslip-sig-line">Employee Signature / Date</div>
        </div>
    </div>

    <div class="payslip-doc-footer">
        Confidential Pay Statement &bull; Issued by {{ $premiseName }}@if($address !== '') &bull; {{ $address }}@endif @if($phone !== '') &bull; Tel: {{ $phone }}@endif
    </div>
</div>
@endsection

@section('scripts')
<script>
    window.printPayStubDocument = function () {
        const docEl = document.getElementById('payslip-document');
        if (!docEl) {
            window.print();
            return;
        }

        const oldFrame = document.getElementById('payslip-print-frame');
        if (oldFrame) oldFrame.remove();

        const clone = docEl.cloneNode(true);
        clone.removeAttribute('id');
        clone.classList.remove('glass-panel');

        const iframe = document.createElement('iframe');
        iframe.id = 'payslip-print-frame';
        iframe.style.cssText = 'position:fixed;left:-10000px;top:0;width:210mm;height:297mm;border:0;opacity:0;pointer-events:none;';
        document.body.appendChild(iframe);

        const safeTitle = @json('Pay Stub - ' . $item->employee_name . ($run ? ' (' . $run->run_number . ')' : ''));
        const doc = iframe.contentWindow.document;
        doc.open();
        doc.write(`<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title></title>
<style>
    @page { size: A4 portrait; margin: 12mm; }
    * { box-sizing: border-box; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
    html, body {
        margin: 0;
        padding: 0;
        background: #ffffff;
        color: #0f172a;
        font-family: 'Segoe UI', Arial, Helvetica, sans-serif;
        font-size: 9.5pt;
        line-height: 1.38;
        --text-main: #0f172a;
        --text-muted: #475569;
        --card-border: #cbd5e1;
    }
    .payslip-sheet { width: 100%; max-width: 100%; margin: 0; padding: 0; }
    .payslip-letterhead { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; padding-bottom: 12px; margin-bottom: 12px; border-bottom: 2px solid #0f172a; }
    .payslip-brand-block { display: flex; align-items: flex-start; gap: 12px; flex: 1 1 auto; }
    .payslip-logo { width: 58px; height: 58px; object-fit: contain; border-radius: 8px; border: 1px solid #cbd5e1; background: #ffffff; padding: 3px; flex-shrink: 0; }
    .payslip-logo-fallback { width: 58px; height: 58px; border-radius: 8px; background: #0f172a; color: #ffffff; font-size: 20pt; font-weight: 800; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
    .payslip-company-name { font-size: 14pt; font-weight: 800; text-transform: uppercase; margin: 0; color: #0f172a; }
    .payslip-legal-name { font-size: 9pt; font-weight: 600; color: #1e293b; margin-top: 2px; }
    .payslip-letterhead-meta { font-size: 8pt; color: #475569; margin-top: 3px; line-height: 1.4; }
    .payslip-doc-box { text-align: right; flex-shrink: 0; }
    .payslip-doc-badge { display: inline-block; padding: 3px 9px; border-radius: 5px; background: #ecfdf5; border: 1px solid #6ee7b7; color: #047857; font-size: 8pt; font-weight: 800; letter-spacing: 0.08em; text-transform: uppercase; }
    .payslip-doc-meta { margin-top: 5px; font-size: 8pt; color: #475569; line-height: 1.45; }
    .payslip-meta-strip { display: flex; justify-content: space-between; gap: 12px; border-bottom: 1px solid #cbd5e1; padding-bottom: 10px; margin-bottom: 12px; font-size: 8.5pt; }
    .payslip-grid-2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px; margin-bottom: 12px; }
    .payslip-row { display: flex; justify-content: space-between; align-items: center; gap: 8px; padding: 3.5px 0; border-bottom: 1px solid #e2e8f0; font-size: 8.5pt; color: #0f172a; }
    h3 { font-size: 9.5pt !important; font-weight: 800 !important; color: #0f172a !important; }
    strong { color: #0f172a; }
    .payslip-net-banner { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 10px 14px; border-radius: 8px; background: #ecfdf5; border: 1.5px solid #34d399; margin-top: 8px; }
    .payslip-signatures { margin-top: 14px; padding-top: 10px; border-top: 1px solid #cbd5e1; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px; font-size: 8pt; color: #475569; }
    .payslip-sig-line { margin-top: 22px; padding-top: 4px; border-top: 1px dashed #94a3b8; font-weight: 600; color: #0f172a; }
    .payslip-doc-footer { margin-top: 10px; text-align: center; font-size: 7.5pt; color: #64748b; }
</style>
</head>
<body></body>
</html>`);
        doc.close();
        doc.title = safeTitle;
        doc.body.appendChild(doc.importNode(clone, true));

        let printed = false;
        const triggerPrint = () => {
            if (printed) return;
            printed = true;
            iframe.contentWindow.focus();
            iframe.contentWindow.print();
        };

        iframe.contentWindow.addEventListener('afterprint', () => {
            setTimeout(() => iframe.remove(), 300);
        }, { once: true });

        const imgs = Array.from(doc.querySelectorAll('img'));
        if (imgs.length === 0) {
            setTimeout(triggerPrint, 80);
        } else {
            let pending = imgs.length;
            const onSettled = () => {
                pending -= 1;
                if (pending <= 0) {
                    setTimeout(triggerPrint, 60);
                }
            };
            imgs.forEach((img) => {
                if (img.complete) {
                    onSettled();
                } else {
                    img.addEventListener('load', onSettled, { once: true });
                    img.addEventListener('error', onSettled, { once: true });
                }
            });
            setTimeout(triggerPrint, 1000);
        }
    };
</script>
@endsection
