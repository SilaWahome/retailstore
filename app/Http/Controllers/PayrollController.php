<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\PublicHoliday;
use App\Models\Branch;
use App\Models\EmployeePayrollProfile;
use App\Models\PayrollAuditLog;
use App\Models\PayrollJournalEntry;
use App\Models\PayrollPolicy;
use App\Models\PayrollRun;
use App\Models\PayrollRunItem;
use App\Models\SalaryAdvance;
use App\Models\Sale;
use App\Models\User;
use App\Services\PayrollCalculatorService;
use App\Support\PayrollJurisdiction;
use App\Support\ServerAttribution;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Throwable;

class PayrollController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        $this->authorizePayrollViewer($user);
        $tenantId = $user->tenant_id;

        $policy = PayrollPolicy::forTenant($tenantId);
        $branches = Branch::where('tenant_id', $tenantId)->where('is_active', true)->orderBy('name')->get();
        $staffUsers = User::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('role', '!=', 'superadmin')
            ->orderBy('name')
            ->get();

        $profiles = EmployeePayrollProfile::where('tenant_id', $tenantId)
            ->with(['user', 'branch'])
            ->get()
            ->keyBy('user_id');

        $runs = PayrollRun::where('tenant_id', $tenantId)
            ->with(['branch', 'creator', 'approver'])
            ->orderByDesc('period_end')
            ->orderByDesc('id')
            ->get();

        $recentJournals = PayrollJournalEntry::where('tenant_id', $tenantId)
            ->with('payrollRun')
            ->orderByDesc('id')
            ->limit(40)
            ->get();

        $auditLogs = PayrollAuditLog::where('tenant_id', $tenantId)
            ->with(['user', 'payrollRun'])
            ->orderByDesc('created_at')
            ->limit(40)
            ->get();

        $advances = SalaryAdvance::where('tenant_id', $tenantId)
            ->with(['user', 'branch', 'payrollRun', 'issuedByUser'])
            ->orderByDesc('advance_date')
            ->orderByDesc('id')
            ->get();

        $canConfigureOrApprove = $this->canApproveOrConfigure($user);
        $jurisdiction = PayrollJurisdiction::get($policy->country_code);

        return view('payroll.index', compact(
            'policy',
            'jurisdiction',
            'branches',
            'staffUsers',
            'profiles',
            'runs',
            'advances',
            'recentJournals',
            'auditLogs',
            'canConfigureOrApprove'
        ));
    }

    public function updatePolicy(Request $request)
    {
        $user = auth()->user();
        $this->authorizeApproveOrConfigure($user);

        $data = $request->validate([
            'pay_schedule' => 'required|in:weekly,biweekly,monthly',
            'currency_code' => 'nullable|string|max:10',
            'tax_calculation_mode' => 'nullable|in:statutory,flat',
            'overtime_multiplier' => 'required|numeric|min:1|max:5',
            'standard_monthly_hours' => 'required|numeric|min:1|max:744',
            'late_penalty_amount' => 'required|numeric|min:0',
            'tax_rate_percent' => 'required|numeric|min:0|max:100',
            'tax_exempt_threshold' => 'required|numeric|min:0',
            'personal_relief_amount' => 'nullable|numeric|min:0',
            'social_security_employee_percent' => 'required|numeric|min:0|max:50',
            'social_security_employer_percent' => 'required|numeric|min:0|max:50',
            'shif_rate_percent' => 'nullable|numeric|min:0|max:50',
            'shif_min_amount' => 'nullable|numeric|min:0',
            'housing_levy_percent' => 'nullable|numeric|min:0|max:50',
            'nssf_tier1_limit' => 'nullable|numeric|min:0',
            'nssf_tier2_limit' => 'nullable|numeric|min:0',
            'nssf_rate_percent' => 'nullable|numeric|min:0|max:50',
            'anomaly_spike_percent' => 'required|numeric|min:0|max:500',
            'default_payment_method' => 'required|in:mobile_money,bank_transfer,cash,cheque',
        ]);

        $policy = PayrollPolicy::forTenant($user->tenant_id);

        // Country & base currency are permanently locked to store registration
        $update = [
            'pay_schedule' => $data['pay_schedule'],
            'country_code' => $policy->country_code,
            'currency_code' => $policy->currency_code,
            'tax_calculation_mode' => $data['tax_calculation_mode'] ?? $policy->tax_calculation_mode ?? 'statutory',
            'overtime_multiplier' => $data['overtime_multiplier'],
            'standard_monthly_hours' => $data['standard_monthly_hours'],
            'late_penalty_amount' => $data['late_penalty_amount'],
            'tax_rate_percent' => $data['tax_rate_percent'],
            'tax_exempt_threshold' => $data['tax_exempt_threshold'],
            'personal_relief_amount' => array_key_exists('personal_relief_amount', $data) && $data['personal_relief_amount'] !== null
                ? $data['personal_relief_amount']
                : $policy->personal_relief_amount,
            'social_security_employee_percent' => $data['social_security_employee_percent'],
            'social_security_employer_percent' => $data['social_security_employer_percent'],
            'shif_rate_percent' => array_key_exists('shif_rate_percent', $data) && $data['shif_rate_percent'] !== null
                ? $data['shif_rate_percent']
                : $policy->shif_rate_percent,
            'shif_min_amount' => array_key_exists('shif_min_amount', $data) && $data['shif_min_amount'] !== null
                ? $data['shif_min_amount']
                : $policy->shif_min_amount,
            'housing_levy_percent' => array_key_exists('housing_levy_percent', $data) && $data['housing_levy_percent'] !== null
                ? $data['housing_levy_percent']
                : $policy->housing_levy_percent,
            'nssf_tier1_limit' => array_key_exists('nssf_tier1_limit', $data) && $data['nssf_tier1_limit'] !== null
                ? $data['nssf_tier1_limit']
                : $policy->nssf_tier1_limit,
            'nssf_tier2_limit' => array_key_exists('nssf_tier2_limit', $data) && $data['nssf_tier2_limit'] !== null
                ? $data['nssf_tier2_limit']
                : $policy->nssf_tier2_limit,
            'nssf_rate_percent' => array_key_exists('nssf_rate_percent', $data) && $data['nssf_rate_percent'] !== null
                ? $data['nssf_rate_percent']
                : $policy->nssf_rate_percent,
            'anomaly_spike_percent' => $data['anomaly_spike_percent'],
            'default_payment_method' => $data['default_payment_method'],
        ];

        $hasToggles = $request->boolean('has_statutory_toggles');
        foreach (['apply_paye', 'apply_nssf', 'apply_shif', 'apply_housing_levy'] as $boolKey) {
            if ($hasToggles || $request->exists($boolKey)) {
                $update[$boolKey] = $request->boolean($boolKey);
            }
        }

        $policy->update($update);

        $this->audit($user->tenant_id, null, 'policy_updated', $update, $request);

        return redirect()->route('payroll.index', ['tab' => 'policy'])
            ->with('success', 'Payroll rules & statutory rates updated.');
    }

    public function storeProfile(Request $request)
    {
        $user = auth()->user();
        $this->authorizeApproveOrConfigure($user);
        $tenantId = $user->tenant_id;

        $data = $request->validate([
            'user_id' => ['required', Rule::exists('users', 'id')->where('tenant_id', $tenantId)],
            'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('tenant_id', $tenantId)],
            'pay_type' => 'required|in:salaried,hourly,commission,hybrid',
            'base_salary' => 'required|numeric|min:0',
            'hourly_rate' => 'required|numeric|min:0',
            'commission_rate_percent' => 'required|numeric|min:0|max:100',
            'payment_method' => 'required|in:mobile_money,bank_transfer,cash,cheque',
            'bank_name' => 'nullable|string|max:120',
            'bank_account_number' => 'nullable|string|max:80',
            'mobile_money_provider' => 'nullable|string|max:50',
            'mobile_money_number' => 'nullable|string|max:40',
            'tax_id' => 'nullable|string|max:60',
            'annual_leave_days' => 'required|numeric|min:0|max:365',
            'leave_balance_days' => 'required|numeric|min:0|max:365',
            'default_pretax_deduction' => 'required|numeric|min:0',
            'default_posttax_deduction' => 'required|numeric|min:0',
            'is_active' => 'nullable|boolean',
            'salary_adjustment_reason' => 'nullable|string|max:255',
        ]);

        $previousProfile = EmployeePayrollProfile::where('tenant_id', $tenantId)
            ->where('user_id', $data['user_id'])
            ->first();

        $profile = EmployeePayrollProfile::updateOrCreate(
            ['tenant_id' => $tenantId, 'user_id' => $data['user_id']],
            [
                'branch_id' => $data['branch_id'] ?? null,
                'pay_type' => $data['pay_type'],
                'base_salary' => $data['base_salary'],
                'hourly_rate' => $data['hourly_rate'],
                'commission_rate_percent' => $data['commission_rate_percent'],
                'payment_method' => $data['payment_method'],
                'bank_name' => $data['bank_name'] ?? null,
                'bank_account_number' => $data['bank_account_number'] ?? null,
                'mobile_money_provider' => $data['mobile_money_provider'] ?? null,
                'mobile_money_number' => $data['mobile_money_number'] ?? null,
                'tax_id' => $data['tax_id'] ?? null,
                'annual_leave_days' => $data['annual_leave_days'],
                'leave_balance_days' => $data['leave_balance_days'],
                'default_pretax_deduction' => $data['default_pretax_deduction'],
                'default_posttax_deduction' => $data['default_posttax_deduction'],
                'is_active' => $request->boolean('is_active', true),
            ]
        );

        $this->audit($tenantId, null, 'profile_saved', [
            'target_user_id' => $profile->user_id,
            'pay_type' => $profile->pay_type,
            'payment_method' => $profile->payment_method,
            'previous_base_salary' => $previousProfile ? (float) $previousProfile->base_salary : null,
            'new_base_salary' => (float) $profile->base_salary,
            'previous_hourly_rate' => $previousProfile ? (float) $previousProfile->hourly_rate : null,
            'new_hourly_rate' => (float) $profile->hourly_rate,
            'salary_adjustment_reason' => $data['salary_adjustment_reason'] ?? null,
        ], $request);

        return redirect()->route('payroll.index', ['tab' => 'profiles'])
            ->with('success', 'Employee payroll profile saved.');
    }

    public function storeAdvance(Request $request)
    {
        $user = auth()->user();
        $this->authorizeApproveOrConfigure($user);
        $tenantId = $user->tenant_id;

        $data = $request->validate([
            'user_id' => [
                'required',
                Rule::exists('users', 'id')->where(fn ($q) => $q->where('tenant_id', $tenantId)),
            ],
            'branch_id' => [
                'nullable',
                Rule::exists('branches', 'id')->where(fn ($q) => $q->where('tenant_id', $tenantId)),
            ],
            'amount' => 'required|numeric|min:0.01',
            'advance_date' => 'required|date',
            'payment_method' => 'required|in:cash,mobile_money,bank_transfer,cheque',
            'reference' => 'nullable|string|max:100',
            'reason' => 'nullable|string|max:255',
        ]);

        $advance = SalaryAdvance::create([
            'tenant_id' => $tenantId,
            'user_id' => $data['user_id'],
            'branch_id' => $data['branch_id'] ?? null,
            'amount' => round((float) $data['amount'], 2),
            'advance_date' => $data['advance_date'],
            'payment_method' => $data['payment_method'],
            'reference' => $data['reference'] ?? null,
            'reason' => $data['reason'] ?? '',
            'status' => 'pending',
            'issued_by' => $user->id,
        ]);

        $this->audit($tenantId, null, 'salary_advance_issued', [
            'advance_id' => $advance->id,
            'target_user_id' => $advance->user_id,
            'amount' => (float) $advance->amount,
            'payment_method' => $advance->payment_method,
            'reference' => $advance->reference,
            'reason' => $advance->reason,
        ], $request);

        return redirect()->route('payroll.index', ['tab' => 'advances'])
            ->with('success', 'Salary advance recorded and queued for recovery in the next pay run.');
    }

    public function cancelAdvance(Request $request, SalaryAdvance $advance)
    {
        $user = auth()->user();
        $this->authorizeApproveOrConfigure($user);
        $this->ensureSameTenant($advance->tenant_id);

        if ($advance->status !== 'pending') {
            return redirect()->route('payroll.index', ['tab' => 'advances'])
                ->withErrors(['error' => 'Only pending salary advances can be cancelled.']);
        }

        $advance->update(['status' => 'cancelled']);

        $this->audit($advance->tenant_id, null, 'salary_advance_cancelled', [
            'advance_id' => $advance->id,
            'target_user_id' => $advance->user_id,
            'amount' => (float) $advance->amount,
        ], $request);

        return redirect()->route('payroll.index', ['tab' => 'advances'])
            ->with('success', 'Pending salary advance cancelled.');
    }

    public function storeRun(Request $request, PayrollCalculatorService $calculator)
    {
        $user = auth()->user();
        $this->authorizePayrollViewer($user);
        $tenantId = $user->tenant_id;

        $data = $request->validate([
            'period_start' => 'required|date',
            'period_end' => 'required|date|after_or_equal:period_start',
            'pay_date' => 'required|date',
            'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('tenant_id', $tenantId)],
            'notes' => 'nullable|string|max:1000',
            'tax_calculation_mode' => 'nullable|in:statutory,flat',
            'tax_rate_percent' => 'nullable|numeric|min:0|max:100',
            'social_security_employee_percent' => 'nullable|numeric|min:0|max:50',
            'social_security_employer_percent' => 'nullable|numeric|min:0|max:50',
        ]);

        $profilesQuery = EmployeePayrollProfile::with('user')
            ->where('tenant_id', $tenantId)
            ->where('is_active', true);

        if (!empty($data['branch_id'])) {
            $profilesQuery->where('branch_id', $data['branch_id']);
        }

        $profiles = $profilesQuery->get();
        if ($profiles->isEmpty()) {
            return back()->withErrors(['error' => 'No active employee payroll profiles found. Configure at least one employee profile first.']);
        }

        $policy = PayrollPolicy::forTenant($tenantId);
        $policySnapshot = $policy->toArray();
        $tenantModel = \App\Models\Tenant::find($tenantId);
        $policySnapshot['min_commission_sales'] = $tenantModel
            ? $tenantModel->effectiveMinCommissionSales()
            : \App\Models\Tenant::DEFAULT_MIN_COMMISSION_SALES;
        if ($this->canApproveOrConfigure($user)) {
            if (!empty($data['tax_calculation_mode'])) {
                $policySnapshot['tax_calculation_mode'] = $data['tax_calculation_mode'];
            }
            $hasToggles = $request->boolean('has_statutory_toggles');
            foreach (['apply_paye', 'apply_nssf', 'apply_shif', 'apply_housing_levy'] as $boolKey) {
                if ($hasToggles || $request->exists($boolKey)) {
                    $policySnapshot[$boolKey] = $request->boolean($boolKey);
                }
            }
            foreach (['tax_rate_percent', 'social_security_employee_percent', 'social_security_employer_percent'] as $rateField) {
                if (array_key_exists($rateField, $data) && $data[$rateField] !== null) {
                    $policySnapshot[$rateField] = round((float) $data[$rateField], 2);
                }
            }
        }
        $payDate = Carbon::parse($data['pay_date']);
        $periodStart = Carbon::parse($data['period_start'])->startOfDay();
        $periodEnd = Carbon::parse($data['period_end'])->endOfDay();

        $offDaysCount = 0;
        for ($d = $periodStart->copy()->startOfDay(); $d->lte($periodEnd); $d->addDay()) {
            if ($d->isSunday()) {
                $offDaysCount++;
            }
        }

        $run = DB::transaction(function () use ($user, $tenantId, $data, $profiles, $policy, $policySnapshot, $payDate, $periodStart, $periodEnd, $offDaysCount, $calculator) {
            $countThisYear = PayrollRun::where('tenant_id', $tenantId)
                ->whereYear('created_at', now()->year)
                ->count() + 1;
            $runNumber = 'PR-' . $tenantId . '-' . now()->format('Ym') . '-' . str_pad((string) $countThisYear, 3, '0', STR_PAD_LEFT);

            $run = PayrollRun::create([
                'tenant_id' => $tenantId,
                'branch_id' => $data['branch_id'] ?? null,
                'country_code' => $policy->country_code,
                'run_number' => $runNumber,
                'period_start' => $periodStart->toDateString(),
                'period_end' => $periodEnd->toDateString(),
                'pay_date' => $payDate->toDateString(),
                'pay_schedule' => $policy->pay_schedule,
                'currency_code' => $policy->currency_code,
                'status' => 'draft',
                'policy_snapshot' => $policySnapshot,
                'created_by' => $user->id,
                'notes' => $data['notes'] ?? null,
            ]);

            Attendance::autoCloseOpenShifts((int) $tenantId);

            $pendingAdvancesByUser = SalaryAdvance::where('tenant_id', $tenantId)
                ->where('status', 'pending')
                ->get()
                ->groupBy('user_id');

            foreach ($profiles as $profile) {
                $emp = $profile->user;
                if (!$emp) {
                    continue;
                }

                // Pull approved Attendance hours and late days for the period
                $attRecords = Attendance::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('user_id', $emp->id)
                    ->whereNotNull('check_in')
                    ->whereBetween('date', [$periodStart->toDateString(), $periodEnd->toDateString()])
                    ->get();

                $holidaysByDate = PublicHoliday::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->whereBetween('holiday_date', [$periodStart->toDateString(), $periodEnd->toDateString()])
                    ->get()
                    ->keyBy(fn ($h) => $h->holiday_date->toDateString());

                $hoursWorked = 0.0;
                $overtimeHours = 0.0;
                $holidayHours = 0.0;
                $lateDays = 0;
                foreach ($attRecords as $att) {
                    if ($att->status === 'late') {
                        $lateDays++;
                    }
                    $ot = Attendance::calculateOvertimeBreakdown($att, $holidaysByDate);
                    $hoursWorked += $ot['hours_worked'];
                    $overtimeHours += $ot['overtime_hours'];
                    if ($ot['is_public_holiday']) {
                        $holidayHours += $ot['hours_worked'];
                    }
                }

                // Default standard hours for salaried/hybrid workers when time logs weren't tracked hourly
                if (in_array($profile->pay_type, ['salaried', 'hybrid'], true) && $hoursWorked <= 0 && $attRecords->isEmpty()) {
                    $hoursWorked = (float) $policy->standard_monthly_hours;
                }

                // Pull Sales volume attributed to this worker (tickets served by them or rung directly without another server)
                $salesVolume = (float) ServerAttribution::salesQueryForUser($tenantId, $emp, $periodStart, $periodEnd)
                    ->sum('total');

                $priorStats = $this->priorYtdAndPreviousItem($tenantId, $emp->id, $payDate->year, $run->id);

                $pendingAdvanceTotal = round((float) ($pendingAdvancesByUser->get($emp->id)?->sum('amount') ?? 0), 2);

                $item = new PayrollRunItem([
                    'tenant_id' => $tenantId,
                    'payroll_run_id' => $run->id,
                    'user_id' => $emp->id,
                    'employee_name' => $emp->name,
                    'employee_role' => $emp->role,
                    'pay_type' => $profile->pay_type,
                    'payment_method' => $profile->payment_method,
                    'payment_destination' => $profile->paymentDestinationLabel(),
                    'profile_snapshot' => $profile->toArray(),
                    'hours_worked' => round($hoursWorked, 2),
                    'overtime_hours' => round($overtimeHours, 2),
                    'late_days' => $lateDays,
                    'unpaid_leave_days' => 0,
                    'sales_volume' => round($salesVolume, 2),
                    'bonuses' => 0,
                    'reimbursements' => 0,
                    'retro_adjustment' => 0,
                    'pretax_deductions' => (float) $profile->default_pretax_deduction,
                    'posttax_deductions' => (float) $profile->default_posttax_deduction,
                    'taxable_allowances' => 0,
                    'non_taxable_allowances' => 0,
                    'absenteeism_deduction' => 0,
                    'attendance_irregularity_deduction' => 0,
                    'early_checkout_deduction' => 0,
                    'task_penalties' => 0,
                    'salary_advances' => $pendingAdvanceTotal,
                    'statutory_breakdown' => [
                        'attendance' => [
                            'attendances_count' => $attRecords->count(),
                            'off_days_count' => $offDaysCount,
                            'holiday_hours' => round($holidayHours, 2),
                        ],
                    ],
                ]);

                $calculator->recalculateItem($item, $policySnapshot, $priorStats['previous_item'], $priorStats['ytd']);
                $item->save();
            }

            $calculator->recalculateRunTotals($run);

            return $run;
        });

        $this->audit($tenantId, $run->id, 'run_created', [
            'run_number' => $run->run_number,
            'employees_count' => $run->items()->count(),
        ], $request);

        return redirect()->route('payroll.runs.show', $run)
            ->with('success', "Pay run {$run->run_number} generated in Draft mode. Review figures before approving.");
    }

    public function showRun(PayrollRun $run)
    {
        $user = auth()->user();
        $this->authorizePayrollViewer($user);
        $this->ensureSameTenant($run->tenant_id);

        $run->load(['items.user', 'journalEntries', 'auditLogs.user', 'branch', 'creator', 'approver', 'tenant']);
        $canApproveOrConfigure = $this->canApproveOrConfigure($user);
        $jurisdiction = PayrollJurisdiction::get($run->country_code ?? $run->tenant?->country_code ?? 'UG');

        return view('payroll.show', compact('run', 'canApproveOrConfigure', 'jurisdiction'));
    }

    public function updateRunItem(Request $request, PayrollRun $run, PayrollRunItem $item, PayrollCalculatorService $calculator)
    {
        $user = auth()->user();
        $this->authorizePayrollViewer($user);
        $this->ensureSameTenant($run->tenant_id);

        if ($item->payroll_run_id !== $run->id) {
            abort(404);
        }

        if ($run->isLocked()) {
            return back()->withErrors(['error' => 'This pay run is approved/locked. Make corrections via a Retro Adjustment on the next pay run.'], 'default')->setStatusCode(422);
        }

        $data = $request->validate([
            'hours_worked' => 'required|numeric|min:0|max:744',
            'overtime_hours' => 'required|numeric|min:0|max:400',
            'unpaid_leave_days' => 'required|numeric|min:0|max:31',
            'bonuses' => 'required|numeric|min:0',
            'reimbursements' => 'required|numeric|min:0',
            'retro_adjustment' => 'required|numeric',
            'pretax_deductions' => 'required|numeric|min:0',
            'posttax_deductions' => 'required|numeric|min:0',
            'payment_method' => 'required|in:mobile_money,bank_transfer,cash,cheque',
            'taxable_allowances' => 'nullable|numeric|min:0',
            'non_taxable_allowances' => 'nullable|numeric|min:0',
            'absenteeism_deduction' => 'nullable|numeric|min:0',
            'attendance_irregularity_deduction' => 'nullable|numeric|min:0',
            'early_checkout_deduction' => 'nullable|numeric|min:0',
            'task_penalties' => 'nullable|numeric|min:0',
            'salary_advances' => 'nullable|numeric|min:0',
            'base_salary' => 'nullable|numeric|min:0',
        ]);

        if (array_key_exists('base_salary', $data) && $data['base_salary'] !== null) {
            $snapshot = $item->profile_snapshot ?? [];
            $snapshot['base_salary'] = round((float) $data['base_salary'], 2);
            $item->profile_snapshot = $snapshot;
        }
        unset($data['base_salary']);

        foreach ([
            'taxable_allowances',
            'non_taxable_allowances',
            'absenteeism_deduction',
            'attendance_irregularity_deduction',
            'early_checkout_deduction',
            'task_penalties',
            'salary_advances',
        ] as $optField) {
            if (!array_key_exists($optField, $data) || $data[$optField] === null) {
                unset($data[$optField]);
            }
        }

        $item->fill($data);
        $priorStats = $this->priorYtdAndPreviousItem($run->tenant_id, $item->user_id, $run->pay_date->year, $run->id);
        $calculator->recalculateItem($item, $run->policy_snapshot ?? [], $priorStats['previous_item'], $priorStats['ytd']);
        $item->save();

        if ($run->status === 'draft') {
            $run->update(['status' => 'reviewed']);
        }
        $calculator->recalculateRunTotals($run);

        $this->audit($run->tenant_id, $run->id, 'run_item_adjusted', [
            'employee' => $item->employee_name,
            'net_pay' => $item->net_pay,
        ], $request);

        return redirect()->route('payroll.runs.show', $run)
            ->with('success', "Updated pay figures for {$item->employee_name}.");
    }

    public function updateRunRates(Request $request, PayrollRun $run, PayrollCalculatorService $calculator)
    {
        $user = auth()->user();
        $this->authorizeApproveOrConfigure($user);
        $this->ensureSameTenant($run->tenant_id);

        if ($run->isLocked()) {
            return back()->withErrors(['error' => 'This pay run is approved/locked. Make corrections via a Retro Adjustment on the next pay run.'], 'default')->setStatusCode(422);
        }

        $data = $request->validate([
            'tax_calculation_mode' => 'nullable|in:statutory,flat',
            'tax_rate_percent' => 'nullable|numeric|min:0|max:100',
            'social_security_employee_percent' => 'nullable|numeric|min:0|max:50',
            'social_security_employer_percent' => 'nullable|numeric|min:0|max:50',
            'tax_exempt_threshold' => 'nullable|numeric|min:0',
            'personal_relief_amount' => 'nullable|numeric|min:0',
            'shif_rate_percent' => 'nullable|numeric|min:0|max:50',
            'housing_levy_percent' => 'nullable|numeric|min:0|max:50',
        ]);

        $policySnapshot = $run->policy_snapshot ?? [];
        if (!empty($data['tax_calculation_mode'])) {
            $policySnapshot['tax_calculation_mode'] = $data['tax_calculation_mode'];
        }
        $hasToggles = $request->boolean('has_statutory_toggles');
        foreach (['apply_paye', 'apply_nssf', 'apply_shif', 'apply_housing_levy'] as $boolKey) {
            if ($hasToggles || $request->exists($boolKey)) {
                $policySnapshot[$boolKey] = $request->boolean($boolKey);
            }
        }
        foreach ([
            'tax_rate_percent',
            'social_security_employee_percent',
            'social_security_employer_percent',
            'tax_exempt_threshold',
            'personal_relief_amount',
            'shif_rate_percent',
            'housing_levy_percent',
        ] as $numField) {
            if (array_key_exists($numField, $data) && $data[$numField] !== null) {
                $policySnapshot[$numField] = round((float) $data[$numField], 2);
            }
        }

        DB::transaction(function () use ($run, $policySnapshot, $calculator) {
            $run->policy_snapshot = $policySnapshot;
            if ($run->status === 'draft') {
                $run->status = 'reviewed';
            }
            $run->save();

            foreach ($run->items()->get() as $item) {
                $priorStats = $this->priorYtdAndPreviousItem($run->tenant_id, $item->user_id, $run->pay_date->year, $run->id);
                $calculator->recalculateItem($item, $policySnapshot, $priorStats['previous_item'], $priorStats['ytd']);
                $item->save();
            }

            $calculator->recalculateRunTotals($run);
        });

        $this->audit($run->tenant_id, $run->id, 'run_rates_updated', [
            'tax_rate_percent' => $policySnapshot['tax_rate_percent'],
            'social_security_employee_percent' => $policySnapshot['social_security_employee_percent'],
            'social_security_employer_percent' => $policySnapshot['social_security_employer_percent'],
            'tax_exempt_threshold' => $policySnapshot['tax_exempt_threshold'] ?? 0,
        ], $request);

        return redirect()->route('payroll.runs.show', $run)
            ->with('success', "Updated tax and statutory rates for {$run->run_number} and recalculated all employees.");
    }

    public function approveRun(Request $request, PayrollRun $run)
    {
        $user = auth()->user();
        $this->authorizeApproveOrConfigure($user);
        $this->ensureSameTenant($run->tenant_id);

        if ($run->isLocked()) {
            return redirect()->route('payroll.runs.show', $run)
                ->with('success', "Pay run {$run->run_number} is already locked.");
        }

        DB::transaction(function () use ($run, $user) {
            $run->update([
                'status' => 'approved',
                'approved_by' => $user->id,
                'approved_at' => now(),
            ]);

            $recoveredUserIds = $run->items()
                ->where('salary_advances', '>', 0)
                ->pluck('user_id')
                ->filter()
                ->values();

            if ($recoveredUserIds->isNotEmpty()) {
                SalaryAdvance::where('tenant_id', $run->tenant_id)
                    ->whereIn('user_id', $recoveredUserIds)
                    ->where('status', 'pending')
                    ->where('created_at', '<=', $run->created_at ?? now())
                    ->update([
                        'status' => 'recovered',
                        'payroll_run_id' => $run->id,
                        'recovered_at' => now(),
                    ]);
            }
        });

        $this->audit($run->tenant_id, $run->id, 'run_approved_and_locked', [
            'run_number' => $run->run_number,
            'total_gross' => $run->total_gross,
            'total_net' => $run->total_net,
        ], $request);

        return redirect()->route('payroll.runs.show', $run)
            ->with('success', "Pay run {$run->run_number} approved and snapshots locked.");
    }

    public function postJournal(Request $request, PayrollRun $run, PayrollCalculatorService $calculator)
    {
        $user = auth()->user();
        $this->authorizeApproveOrConfigure($user);
        $this->ensureSameTenant($run->tenant_id);

        try {
            $result = $calculator->postDisbursementJournal($run, $user->id);
        } catch (Throwable $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        if ($result['already_posted']) {
            return redirect()->route('payroll.runs.show', $run)
                ->with('success', "Disbursement journal for {$run->run_number} was already posted (idempotency guard prevented duplicate entries).");
        }

        $this->audit($run->tenant_id, $run->id, 'disbursement_journal_posted', [
            'run_number' => $run->run_number,
            'entries_count' => $result['entries']->count(),
        ], $request);

        return redirect()->route('payroll.runs.show', $run)
            ->with('success', "Balanced Disbursement Journal posted for {$run->run_number} (no live disbursement executed).");
    }

    public function markPaid(Request $request, PayrollRun $run)
    {
        $user = auth()->user();
        $this->authorizeApproveOrConfigure($user);
        $this->ensureSameTenant($run->tenant_id);

        if (!$run->isLocked()) {
            return back()->withErrors(['error' => 'Approve and lock this pay run before marking salaries as paid.']);
        }

        $data = $request->validate([
            'payment_reference' => 'nullable|string|max:120',
            'include_statutory' => 'nullable|boolean',
        ]);

        $updates = [
            'paid_at' => $run->paid_at ?? now(),
            'paid_by' => $run->paid_by ?? $user->id,
        ];

        $ref = trim((string) ($data['payment_reference'] ?? ''));
        if ($ref !== '') {
            $updates['payment_reference'] = $ref;
        }
        if ($request->boolean('include_statutory')) {
            $updates['statutory_paid_at'] = $run->statutory_paid_at ?? now();
        }

        $run->update($updates);

        $this->audit($run->tenant_id, $run->id, 'run_marked_paid', [
            'run_number' => $run->run_number,
            'total_net' => $run->total_net,
            'include_statutory' => $request->boolean('include_statutory'),
            'payment_reference' => $run->payment_reference,
        ], $request);

        return redirect()->route('payroll.runs.show', $run)
            ->with('success', "Salaries for {$run->run_number} marked as paid/disbursed. Cash on Hand and Salaries Payable updated.");
    }

    public function markStatutoryPaid(Request $request, PayrollRun $run)
    {
        $user = auth()->user();
        $this->authorizeApproveOrConfigure($user);
        $this->ensureSameTenant($run->tenant_id);

        if (!$run->isLocked()) {
            return back()->withErrors(['error' => 'Approve and lock this pay run before marking statutory taxes remitted.']);
        }

        $run->update([
            'statutory_paid_at' => $run->statutory_paid_at ?? now(),
        ]);

        $this->audit($run->tenant_id, $run->id, 'run_statutory_marked_paid', [
            'run_number' => $run->run_number,
            'statutory_total' => $run->statutoryLiabilityTotal(),
        ], $request);

        return redirect()->route('payroll.runs.show', $run)
            ->with('success', "Statutory payroll payables (PAYE/NSSF) for {$run->run_number} marked as remitted.");
    }

    public function exportJournalCsv(PayrollRun $run)
    {
        $user = auth()->user();
        $this->authorizePayrollViewer($user);
        $this->ensureSameTenant($run->tenant_id);

        $entries = $run->journalEntries()->orderBy('id')->get();
        $filename = "GL-Journal-{$run->run_number}.csv";

        return response()->streamDownload(function () use ($entries) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date', 'Reference', 'Account Code', 'Account Name', 'Payment Method', 'Debit', 'Credit', 'Memo']);
            foreach ($entries as $entry) {
                fputcsv($out, [
                    $entry->entry_date?->toDateString() ?? '-',
                    $entry->reference,
                    $entry->account_code,
                    $entry->account_name,
                    $entry->payment_method ? strtoupper(str_replace('_', ' ', $entry->payment_method)) : '-',
                    number_format($entry->debit, 2, '.', ''),
                    number_format($entry->credit, 2, '.', ''),
                    $entry->memo ?? '',
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function exportTaxCsv(PayrollRun $run)
    {
        $user = auth()->user();
        $this->authorizePayrollViewer($user);
        $this->ensureSameTenant($run->tenant_id);

        $items = $run->items()->orderBy('employee_name')->get();
        $isKenya = strtoupper((string) ($run->country_code ?? 'UG')) === 'KE';
        $filename = "Statutory-Tax-Filing-{$run->run_number}.csv";

        return response()->streamDownload(function () use ($items, $isKenya) {
            $out = fopen('php://output', 'w');
            if ($isKenya) {
                fputcsv($out, [
                    'Employee Name',
                    'KRA PIN / Tax ID',
                    'Payment Method',
                    'Gross Pay',
                    'NSSF Tier I (Emp)',
                    'NSSF Tier II (Emp)',
                    'NSSF Employer',
                    'SHIF',
                    'Housing Levy (Emp)',
                    'Housing Levy (Empr)',
                    'Taxable Income',
                    'Gross Tax',
                    'Tax Relief',
                    'PAYE Payable',
                    'Total Statutory Due',
                ]);
                foreach ($items as $item) {
                    $tin = $item->profile_snapshot['tax_id'] ?? '-';
                    $totalStatutory = $item->income_tax
                        + $item->social_security_employee
                        + $item->social_security_employer
                        + $item->shif_deduction
                        + $item->housing_levy_employee
                        + $item->housing_levy_employer;
                    fputcsv($out, [
                        $item->employee_name,
                        $tin ?: '-',
                        strtoupper(str_replace('_', ' ', $item->payment_method)),
                        number_format($item->gross_pay, 2, '.', ''),
                        number_format($item->nssf_tier1, 2, '.', ''),
                        number_format($item->nssf_tier2, 2, '.', ''),
                        number_format($item->social_security_employer, 2, '.', ''),
                        number_format($item->shif_deduction, 2, '.', ''),
                        number_format($item->housing_levy_employee, 2, '.', ''),
                        number_format($item->housing_levy_employer, 2, '.', ''),
                        number_format($item->taxable_income, 2, '.', ''),
                        number_format($item->gross_tax, 2, '.', ''),
                        number_format($item->tax_relief, 2, '.', ''),
                        number_format($item->income_tax, 2, '.', ''),
                        number_format($totalStatutory, 2, '.', ''),
                    ]);
                }
            } else {
                fputcsv($out, [
                    'Employee Name',
                    'TIN / Tax ID',
                    'Payment Method',
                    'Gross Pay',
                    'Taxable Income',
                    'Income Tax (PAYE)',
                    'Employee NSSF / SS',
                    'Employer NSSF / SS',
                    'Total Statutory Due',
                ]);

                foreach ($items as $item) {
                    $tin = $item->profile_snapshot['tax_id'] ?? '-';
                    $totalStatutory = $item->income_tax + $item->social_security_employee + $item->social_security_employer;
                    fputcsv($out, [
                        $item->employee_name,
                        $tin ?: '-',
                        strtoupper(str_replace('_', ' ', $item->payment_method)),
                        number_format($item->gross_pay, 2, '.', ''),
                        number_format($item->taxable_income, 2, '.', ''),
                        number_format($item->income_tax, 2, '.', ''),
                        number_format($item->social_security_employee, 2, '.', ''),
                        number_format($item->social_security_employer, 2, '.', ''),
                        number_format($totalStatutory, 2, '.', ''),
                    ]);
                }
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function exportPayrollCsv(PayrollRun $run)
    {
        $user = auth()->user();
        $this->authorizePayrollViewer($user);
        $this->ensureSameTenant($run->tenant_id);

        $run->loadMissing(['tenant', 'items.user']);
        $items = $run->items->sortBy('employee_name');
        $countryCode = strtoupper((string) ($run->country_code ?? $run->tenant?->country_code ?? 'UG'));
        $isKenya = $countryCode === 'KE';
        $snap = $run->policy_snapshot ?? [];
        $t1Limit = number_format((float) ($snap['nssf_tier1_limit'] ?? 9000), 0);
        $t2Low = number_format(((float) ($snap['nssf_tier1_limit'] ?? 9000)) + 1, 0);
        $t2High = number_format((float) ($snap['nssf_tier2_limit'] ?? 108000), 0);
        $nssfRate = rtrim(rtrim(number_format((float) ($snap['nssf_rate_percent'] ?? 6), 2), '0'), '.');

        $filename = "{$run->tenant?->name} - Payroll for {$run->period_start->format('Y-m-d')} to {$run->period_end->format('Y-m-d')} - {$run->currency_code}.csv";

        return response()->streamDownload(function () use ($items, $run, $isKenya, $t1Limit, $t2Low, $t2High, $nssfRate) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Name', 'Phone', 'Category', 'Type', 'Amount']);
            fputcsv($out, ['Employees', '', '', '', '']);

            foreach ($items as $item) {
                $phone = $item->profile_snapshot['mobile_money_number'] ?? '';
                $name = $item->employee_name;
                $registeredAt = $item->user?->created_at?->format('M d, Y') ?? '-';
                $basicAndOt = round($item->base_pay + $item->overtime_pay + $item->retro_adjustment, 2);
                $allowancesTotal = round($item->taxable_allowances + $item->non_taxable_allowances + $item->reimbursements, 2);
                $otherEarningsExtras = round($item->bonuses + $item->commission_pay, 2);

                $preTaxStat = $isKenya
                    ? round($item->housing_levy_employee + $item->social_security_employee + $item->shif_deduction, 2)
                    : 0.0;
                $totalPreTax = round($preTaxStat + $item->pretax_deductions, 2);
                $totalPostTax = round(($isKenya ? 0.0 : $item->social_security_employee) + $item->posttax_deductions, 2);
                $empDedOnly = round($totalPreTax + $totalPostTax, 2);

                $attInfo = $item->statutory_breakdown['attendance'] ?? ['attendances_count' => 0, 'off_days_count' => 0];

                fputcsv($out, ["{$name}'s Payroll Data - {$run->tenant?->name}", '', '', '', '']);
                fputcsv($out, ['Date Registered', '', '', '', $registeredAt]);
                fputcsv($out, ['Net Pay', '', '', '', $item->net_pay]);

                // Earnings
                fputcsv($out, ['Earnings', '', '', '', '']);
                fputcsv($out, [$name, $phone, 'Earnings', 'Basic Pay', $basicAndOt]);
                fputcsv($out, ['Allowances', '', '', '', $allowancesTotal]);
                fputcsv($out, ['Taxable Allowances', '', '', '', $item->taxable_allowances]);
                fputcsv($out, ['Non-Taxable Allowances', '', '', '', round($item->non_taxable_allowances + $item->reimbursements, 2)]);
                fputcsv($out, ['Commissions & Bonuses', '', '', '', $otherEarningsExtras]);
                fputcsv($out, ['Gross Earnings', '', '', '', $item->gross_pay]);

                // Earnings Adjustments
                fputcsv($out, ['Earnings Adjustments', '', '', '', '']);
                fputcsv($out, [$name, $phone, 'Earnings Adjustments', 'Absenteeism', $item->absenteeism_deduction > 0 ? -$item->absenteeism_deduction : 0]);
                fputcsv($out, [$name, $phone, 'Earnings Adjustments', 'Attendance Irregularities', $item->attendance_irregularity_deduction > 0 ? -$item->attendance_irregularity_deduction : 0]);
                fputcsv($out, [$name, $phone, 'Earnings Adjustments', 'Early Checkout', $item->early_checkout_deduction > 0 ? -$item->early_checkout_deduction : 0]);
                fputcsv($out, [$name, $phone, 'Earnings Adjustments', 'Lateness', $item->late_penalty > 0 ? -$item->late_penalty : 0]);
                fputcsv($out, [$name, $phone, 'Earnings Adjustments', 'Unpaid Leave', $item->unpaid_leave_deduction > 0 ? -$item->unpaid_leave_deduction : 0]);
                fputcsv($out, [$name, $phone, 'Earnings Adjustments', 'Task Penalties', $item->task_penalties > 0 ? -$item->task_penalties : 0]);
                fputcsv($out, ['Total Earnings Adjustments', '', '', '', $item->total_earnings_adjustments > 0 ? -$item->total_earnings_adjustments : 0]);

                // Pre-Tax Deductions
                fputcsv($out, ['Pre-Tax Deductions', '', '', '', '']);
                if ($isKenya) {
                    if ($item->housing_levy_employee > 0) {
                        fputcsv($out, [$name, $phone, 'Pre-Tax Deductions', 'Housing Levy', -$item->housing_levy_employee]);
                    }
                    if ($item->nssf_tier1 > 0 || $item->nssf_tier2 > 0) {
                        fputcsv($out, [$name, $phone, 'Pre-Tax Deductions', "NSSF Tier I ({$nssfRate}% on first {$run->currency_code} {$t1Limit})", -$item->nssf_tier1]);
                        fputcsv($out, [$name, $phone, 'Pre-Tax Deductions', "NSSF Tier II ({$nssfRate}% on {$run->currency_code} {$t2Low}–{$t2High})", -$item->nssf_tier2]);
                    } elseif ($item->social_security_employee > 0) {
                        fputcsv($out, [$name, $phone, 'Pre-Tax Deductions', 'NSSF', -$item->social_security_employee]);
                    }
                    if ($item->shif_deduction > 0) {
                        fputcsv($out, [$name, $phone, 'Pre-Tax Deductions', 'SHIF', -$item->shif_deduction]);
                    }
                }
                if ($item->pretax_deductions > 0) {
                    fputcsv($out, [$name, $phone, 'Pre-Tax Deductions', 'Voluntary Pre-Tax Deductions', -$item->pretax_deductions]);
                }
                if ($totalPreTax <= 0) {
                    fputcsv($out, ['No pre-tax deductions.', '', '', '', 0]);
                }
                fputcsv($out, ['Total Pre-Tax Deductions', '', '', '', $totalPreTax > 0 ? -$totalPreTax : 0]);

                fputcsv($out, ['Taxable Income', '', '', '', $item->taxable_income]);

                // Tax Calculation
                fputcsv($out, ['Tax Calculation', '', '', '', '']);
                fputcsv($out, ['Gross Tax', '', '', '', $item->gross_tax]);
                fputcsv($out, ['Tax Relief', '', '', '', $item->tax_relief]);
                fputcsv($out, ['Tax Payable', '', '', '', $item->income_tax]);

                // Post-Tax Deductions
                fputcsv($out, ['Post-Tax Deductions', '', '', '', '']);
                if (!$isKenya && $item->social_security_employee > 0) {
                    fputcsv($out, [$name, $phone, 'Post-Tax Deductions', 'NSSF Employee', -$item->social_security_employee]);
                }
                if ($item->posttax_deductions > 0) {
                    fputcsv($out, [$name, $phone, 'Post-Tax Deductions', 'Post-Tax / Loans', -$item->posttax_deductions]);
                }
                if ($totalPostTax <= 0) {
                    fputcsv($out, ['No post-tax deductions.', '', '', '', 0]);
                }
                fputcsv($out, ['Total Post-Tax Deductions', '', '', '', $totalPostTax > 0 ? -$totalPostTax : 0]);
                fputcsv($out, ['Salary Advances', '', '', '', $item->salary_advances > 0 ? -$item->salary_advances : 0]);

                // Deduction Summary
                fputcsv($out, ['Deduction Summary', '', '', '', '']);
                fputcsv($out, ['Employee Deductions', '', '', '', $empDedOnly > 0 ? -$empDedOnly : 0]);
                fputcsv($out, ['Earnings Adjustments', '', '', '', $item->total_earnings_adjustments > 0 ? -$item->total_earnings_adjustments : 0]);
                fputcsv($out, ['Salary Advances', '', '', '', $item->salary_advances > 0 ? -$item->salary_advances : 0]);
                fputcsv($out, ['Tax Payable', '', '', '', $item->income_tax > 0 ? -$item->income_tax : 0]);
                fputcsv($out, ['Total Deductions', '', '', '', $item->total_deductions > 0 ? -$item->total_deductions : 0]);
                fputcsv($out, ['Net Pay', '', '', '', $item->net_pay]);

                // Attendance Information
                fputcsv($out, ['Attendance Information', '', '', '', '']);
                fputcsv($out, [$name, $phone, 'Attendances', 'Attendances', (int) ($attInfo['attendances_count'] ?? 0)]);
                fputcsv($out, [$name, $phone, 'Attendances', 'Configured Off Days (sunday)', (int) ($attInfo['off_days_count'] ?? 0)]);
                fputcsv($out, ['', '', '', '', '']);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function myPayslips()
    {
        $user = auth()->user();

        $payslips = PayrollRunItem::with(['payrollRun'])
            ->where('tenant_id', $user->tenant_id)
            ->where('user_id', $user->id)
            ->whereHas('payrollRun', function ($q) {
                $q->whereIn('status', ['approved', 'journaled'])
                    ->orWhereNotNull('paid_at');
            })
            ->orderByDesc('id')
            ->get();

        $ytdGross = (float) $payslips->filter(fn ($p) => $p->payrollRun?->pay_date?->year === now()->year)->sum('gross_pay');
        $ytdTax = (float) $payslips->filter(fn ($p) => $p->payrollRun?->pay_date?->year === now()->year)->sum('income_tax');
        $ytdNet = (float) $payslips->filter(fn ($p) => $p->payrollRun?->pay_date?->year === now()->year)->sum('net_pay');
        $canViewPayrollConsole = $this->canPayrollViewer($user);

        return view('payroll.my-payslips', compact('payslips', 'ytdGross', 'ytdTax', 'ytdNet', 'canViewPayrollConsole'));
    }

    public function showPayslip(PayrollRunItem $item)
    {
        $user = auth()->user();
        $this->ensureSameTenant($item->tenant_id);

        $item->load(['payrollRun.tenant', 'payrollRun.branch', 'user.branch']);
        $isOwner = $item->user_id === $user->id && $item->payrollRun?->isLocked();
        $isAuthorizedViewer = $this->canPayrollViewer($user);

        if (!$isOwner && !$isAuthorizedViewer) {
            abort(403, 'You can only view your own approved payslips.');
        }

        return view('payroll.payslip', compact('item'));
    }

    private function priorYtdAndPreviousItem(int $tenantId, int $userId, int $year, int $excludeRunId): array
    {
        $ytdItems = PayrollRunItem::where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->where('payroll_run_id', '!=', $excludeRunId)
            ->whereHas('payrollRun', function ($q) use ($year) {
                $q->whereIn('status', ['approved', 'journaled'])
                    ->whereYear('pay_date', $year);
            })
            ->get();

        $previousItem = PayrollRunItem::where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->where('payroll_run_id', '!=', $excludeRunId)
            ->whereHas('payrollRun', fn ($q) => $q->whereIn('status', ['approved', 'journaled']))
            ->orderByDesc('id')
            ->first();

        return [
            'ytd' => [
                'gross' => round((float) $ytdItems->sum('gross_pay'), 2),
                'tax' => round((float) $ytdItems->sum('income_tax'), 2),
                'net' => round((float) $ytdItems->sum('net_pay'), 2),
            ],
            'previous_item' => $previousItem,
        ];
    }

    private function canPayrollViewer(User $user): bool
    {
        if (in_array($user->role, ['admin', 'accountant'], true)) {
            return true;
        }
        if ($user->role === 'manager') {
            return $user->tenant?->roleCan('manager', 'view_payroll') ?? false;
        }
        return false;
    }

    private function canApproveOrConfigure(User $user): bool
    {
        return in_array($user->role, ['admin', 'accountant'], true);
    }

    private function authorizePayrollViewer(User $user): void
    {
        if (!$this->canPayrollViewer($user)) {
            abort(403, 'Only admins, managers, or accountants can access payroll management.');
        }

        $tenant = $user->tenant;
        if ($tenant && ($tenant->tenantModules()->exists() || !empty($tenant->selected_modules))) {
            if (!$tenant->canAccess('hr_payroll')) {
                abort(403, 'Your subscription does not include the HR & Payroll module.');
            }
        }
    }

    private function authorizeApproveOrConfigure(User $user): void
    {
        if (!$this->canApproveOrConfigure($user)) {
            abort(403, 'Only admins or accountants can configure payroll rules or approve/journal runs.');
        }
    }

    private function ensureSameTenant(?int $recordTenantId): void
    {
        if ($recordTenantId !== auth()->user()->tenant_id) {
            abort(403);
        }
    }

    private function audit(int $tenantId, ?int $runId, string $action, array $details, Request $request): void
    {
        PayrollAuditLog::create([
            'tenant_id' => $tenantId,
            'payroll_run_id' => $runId,
            'user_id' => auth()->id(),
            'action' => $action,
            'details' => $details,
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
