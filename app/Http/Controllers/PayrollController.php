<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Branch;
use App\Models\EmployeePayrollProfile;
use App\Models\PayrollAuditLog;
use App\Models\PayrollJournalEntry;
use App\Models\PayrollPolicy;
use App\Models\PayrollRun;
use App\Models\PayrollRunItem;
use App\Models\Sale;
use App\Models\User;
use App\Services\PayrollCalculatorService;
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

        $canConfigureOrApprove = $this->canApproveOrConfigure($user);

        return view('payroll.index', compact(
            'policy',
            'branches',
            'staffUsers',
            'profiles',
            'runs',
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
            'currency_code' => 'required|string|max:10',
            'overtime_multiplier' => 'required|numeric|min:1|max:5',
            'standard_monthly_hours' => 'required|numeric|min:1|max:744',
            'late_penalty_amount' => 'required|numeric|min:0',
            'tax_rate_percent' => 'required|numeric|min:0|max:100',
            'tax_exempt_threshold' => 'required|numeric|min:0',
            'social_security_employee_percent' => 'required|numeric|min:0|max:50',
            'social_security_employer_percent' => 'required|numeric|min:0|max:50',
            'anomaly_spike_percent' => 'required|numeric|min:0|max:500',
            'default_payment_method' => 'required|in:mobile_money,bank_transfer,cash,cheque',
        ]);

        $policy = PayrollPolicy::forTenant($user->tenant_id);
        $policy->update($data);

        $this->audit($user->tenant_id, null, 'policy_updated', $data, $request);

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
        ]);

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
        ], $request);

        return redirect()->route('payroll.index', ['tab' => 'profiles'])
            ->with('success', 'Employee payroll profile saved.');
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
        if ($this->canApproveOrConfigure($user)) {
            foreach (['tax_rate_percent', 'social_security_employee_percent', 'social_security_employer_percent'] as $rateField) {
                if (array_key_exists($rateField, $data) && $data[$rateField] !== null) {
                    $policySnapshot[$rateField] = round((float) $data[$rateField], 2);
                }
            }
        }
        $payDate = Carbon::parse($data['pay_date']);
        $periodStart = Carbon::parse($data['period_start'])->startOfDay();
        $periodEnd = Carbon::parse($data['period_end'])->endOfDay();

        $run = DB::transaction(function () use ($user, $tenantId, $data, $profiles, $policy, $policySnapshot, $payDate, $periodStart, $periodEnd, $calculator) {
            $countThisYear = PayrollRun::where('tenant_id', $tenantId)
                ->whereYear('created_at', now()->year)
                ->count() + 1;
            $runNumber = 'PR-' . $tenantId . '-' . now()->format('Ym') . '-' . str_pad((string) $countThisYear, 3, '0', STR_PAD_LEFT);

            $run = PayrollRun::create([
                'tenant_id' => $tenantId,
                'branch_id' => $data['branch_id'] ?? null,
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

            foreach ($profiles as $profile) {
                $emp = $profile->user;
                if (!$emp) {
                    continue;
                }

                // Pull approved Attendance hours and late days for the period
                $attRecords = Attendance::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('user_id', $emp->id)
                    ->whereBetween('date', [$periodStart->toDateString(), $periodEnd->toDateString()])
                    ->get();

                $hoursWorked = 0.0;
                $lateDays = 0;
                foreach ($attRecords as $att) {
                    if ($att->status === 'late') {
                        $lateDays++;
                    }
                    if ($att->hours_worked !== null) {
                        $hoursWorked += (float) $att->hours_worked;
                    } elseif ($att->check_in && $att->check_out) {
                        $inAt = Carbon::parse($att->date . ' ' . $att->check_in);
                        $outAt = Carbon::parse($att->date . ' ' . $att->check_out);
                        $hoursWorked += round(max(0, $inAt->diffInMinutes($outAt)) / 60, 2);
                    }
                }

                // Default standard hours for salaried/hybrid workers when time logs weren't tracked hourly
                if (in_array($profile->pay_type, ['salaried', 'hybrid'], true) && $hoursWorked <= 0 && $attRecords->isEmpty()) {
                    $hoursWorked = (float) $policy->standard_monthly_hours;
                }

                // Pull Sales volume for commission/hybrid workers
                $salesVolume = (float) Sale::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('user_id', $emp->id)
                    ->whereNull('deleted_at')
                    ->whereBetween('created_at', [$periodStart, $periodEnd])
                    ->sum('total');

                $priorStats = $this->priorYtdAndPreviousItem($tenantId, $emp->id, $payDate->year, $run->id);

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
                    'overtime_hours' => 0,
                    'late_days' => $lateDays,
                    'unpaid_leave_days' => 0,
                    'sales_volume' => round($salesVolume, 2),
                    'bonuses' => 0,
                    'reimbursements' => 0,
                    'retro_adjustment' => 0,
                    'pretax_deductions' => (float) $profile->default_pretax_deduction,
                    'posttax_deductions' => (float) $profile->default_posttax_deduction,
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

        $run->load(['items.user', 'journalEntries', 'auditLogs.user', 'branch', 'creator', 'approver']);
        $canApproveOrConfigure = $this->canApproveOrConfigure($user);

        return view('payroll.show', compact('run', 'canApproveOrConfigure'));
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
        ]);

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
            'tax_rate_percent' => 'required|numeric|min:0|max:100',
            'social_security_employee_percent' => 'required|numeric|min:0|max:50',
            'social_security_employer_percent' => 'required|numeric|min:0|max:50',
            'tax_exempt_threshold' => 'nullable|numeric|min:0',
        ]);

        $policySnapshot = $run->policy_snapshot ?? [];
        $policySnapshot['tax_rate_percent'] = round((float) $data['tax_rate_percent'], 2);
        $policySnapshot['social_security_employee_percent'] = round((float) $data['social_security_employee_percent'], 2);
        $policySnapshot['social_security_employer_percent'] = round((float) $data['social_security_employer_percent'], 2);
        if (array_key_exists('tax_exempt_threshold', $data) && $data['tax_exempt_threshold'] !== null) {
            $policySnapshot['tax_exempt_threshold'] = round((float) $data['tax_exempt_threshold'], 2);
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

        $run->update([
            'status' => 'approved',
            'approved_by' => $user->id,
            'approved_at' => now(),
        ]);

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
        $filename = "Statutory-Tax-Filing-{$run->run_number}.csv";

        return response()->streamDownload(function () use ($items) {
            $out = fopen('php://output', 'w');
            fputcsv($out, [
                'Employee Name',
                'TIN / Tax ID',
                'Payment Method',
                'Gross Pay',
                'Taxable Income',
                'Income Tax (PAYE)',
                'Employee Social Security',
                'Employer Social Security',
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
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function myPayslips()
    {
        $user = auth()->user();

        $payslips = PayrollRunItem::with(['payrollRun'])
            ->where('tenant_id', $user->tenant_id)
            ->where('user_id', $user->id)
            ->whereHas('payrollRun', fn ($q) => $q->whereIn('status', ['approved', 'journaled']))
            ->orderByDesc('id')
            ->get();

        $ytdGross = (float) $payslips->filter(fn ($p) => $p->payrollRun?->pay_date?->year === now()->year)->sum('gross_pay');
        $ytdTax = (float) $payslips->filter(fn ($p) => $p->payrollRun?->pay_date?->year === now()->year)->sum('income_tax');
        $ytdNet = (float) $payslips->filter(fn ($p) => $p->payrollRun?->pay_date?->year === now()->year)->sum('net_pay');

        return view('payroll.my-payslips', compact('payslips', 'ytdGross', 'ytdTax', 'ytdNet'));
    }

    public function showPayslip(PayrollRunItem $item)
    {
        $user = auth()->user();
        $this->ensureSameTenant($item->tenant_id);

        $item->load(['payrollRun.tenant', 'user']);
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
        return in_array($user->role, ['admin', 'manager', 'accountant'], true);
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
