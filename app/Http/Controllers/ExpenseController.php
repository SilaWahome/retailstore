<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\Branch;
use App\Models\Currency;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class ExpenseController extends Controller
{
    public function index()
    {
        $tenantId = auth()->user()->tenant_id;
        $activeBranchId = session('active_branch_id', 'all');

        $query = Expense::with('user', 'branch')->orderByDesc('expense_date')->orderByDesc('created_at');
        if ($activeBranchId !== 'all') {
            $query->where('branch_id', $activeBranchId);
        }
        $expenses = $query->get();

        $baseCurrency = Currency::activeForTenant($tenantId);
        
        $todayQuery = Expense::whereDate('expense_date', Carbon::today());
        if ($activeBranchId !== 'all') {
            $todayQuery->where('branch_id', $activeBranchId);
        }
        $todayTotal = $todayQuery->sum('amount');
        
        $monthQuery = Expense::whereMonth('expense_date', Carbon::now()->month)
            ->whereYear('expense_date', Carbon::now()->year);
        if ($activeBranchId !== 'all') {
            $monthQuery->where('branch_id', $activeBranchId);
        }
        $monthTotal = $monthQuery->sum('amount');

        $branches = Branch::where('tenant_id', $tenantId)->where('is_active', true)->get();

        $dailyTotalsQuery = Expense::selectRaw('expense_date, COUNT(*) as items_count, SUM(amount) as total_amount');
        if ($activeBranchId !== 'all') {
            $dailyTotalsQuery->where('branch_id', $activeBranchId);
        }
        $dailyTotals = $dailyTotalsQuery->groupBy('expense_date')
            ->orderByDesc('expense_date')
            ->limit(30)
            ->get();

        return view('expenses.index', compact('expenses', 'todayTotal', 'monthTotal', 'baseCurrency', 'branches', 'dailyTotals'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'expense_date' => 'required|date',
            'branch_id' => 'nullable|exists:branches,id',
            'items' => 'required_without:amount|array|min:1',
            'items.*.category' => 'required_with:items|string|max:100',
            'items.*.description' => 'nullable|string|max:191',
            'items.*.amount' => 'required_with:items|numeric|min:0.01',
            'amount' => 'required_without:items|numeric|min:0.01',
            'category' => 'required_with:amount|string|max:100',
            'description' => 'nullable|string|max:191',
        ]);

        $activeBranchId = session('active_branch_id');
        $branchId = $request->filled('branch_id')
            ? $request->branch_id
            : (($activeBranchId && $activeBranchId !== 'all') ? $activeBranchId : auth()->user()->branch_id);

        $items = $request->has('items')
            ? $request->input('items')
            : [[
                'amount' => $request->input('amount'),
                'category' => $request->input('category'),
                'description' => $request->input('description'),
            ]];

        $totalLogged = 0;
        DB::transaction(function () use ($items, $branchId, $request, &$totalLogged) {
            foreach ($items as $item) {
                $amount = (float) $item['amount'];
                $totalLogged += $amount;

                Expense::create([
                    'tenant_id' => auth()->user()->tenant_id,
                    'branch_id' => $branchId,
                    'user_id' => auth()->id(),
                    'amount' => $amount,
                    'category' => $item['category'],
                    'description' => $item['description'] ?? null,
                    'expense_date' => $request->expense_date,
                ]);
            }
        });

        $count = count($items);
        $message = $count > 1
            ? "Logged {$count} expenses totaling " . number_format($totalLogged, 2) . " for {$request->expense_date}!"
            : 'Expense recorded successfully!';

        return redirect()->route('expenses.index')->with('success', $message);
    }

    public function destroy(Expense $expense)
    {
        if ($expense->tenant_id !== auth()->user()->tenant_id) {
            abort(403);
        }

        if (!in_array(auth()->user()->role, ['admin', 'manager', 'accountant'])) {
            abort(403, 'Only admins, managers, or accountants can delete expenses.');
        }

        $expense->delete();

        return redirect()->route('expenses.index')->with('success', 'Expense deleted successfully.');
    }
}
