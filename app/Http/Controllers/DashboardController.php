<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Expense;
use App\Models\Product;
use App\Models\User;
use App\Models\PurchaseOrder;
use App\Models\Currency;
use App\Models\Branch;
use App\Models\EmployeePayrollProfile;
use App\Models\InventoryLog;
use App\Support\FinancialAccounting;
use App\Support\ReportPdfBuilder;
use App\Support\ServerAttribution;
use App\Support\YieldCorrelationAnalyzer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Carbon\Carbon;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $tenantId = auth()->user()->tenant_id;
        $baseCurrency = Currency::activeForTenant($tenantId);
        $activeBranchId = session('active_branch_id', 'all');

        $salesQuery = Sale::where('tenant_id', $tenantId);
        $expensesQuery = Expense::where('tenant_id', $tenantId);
        $productsQuery = Product::where('tenant_id', $tenantId);

        if ($activeBranchId !== 'all') {
            $salesQuery->where('branch_id', $activeBranchId);
            $expensesQuery->where('branch_id', $activeBranchId);
            $productsQuery->where(function($q) use ($activeBranchId) {
                $q->where('branch_id', $activeBranchId)->orWhereNull('branch_id');
            });
        }

        // 1. Core Financial Summaries (Base Currency)
        $totalSales = (float) (clone $salesQuery)->sum('total');
        $todaySalesQuery = (clone $salesQuery)->whereBetween('created_at', [now()->startOfDay(), now()->endOfDay()]);
        $todaySalesTotal = (float) (clone $todaySalesQuery)->sum('total');
        $todaySalesCount = (int) (clone $todaySalesQuery)->count();

        $monthSalesQuery = (clone $salesQuery)->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()]);
        $monthSalesTotal = (float) (clone $monthSalesQuery)->sum('total');
        $monthSalesCount = (int) (clone $monthSalesQuery)->count();
        
        $cogsQuery = DB::table('sale_items')
            ->join('products', 'sale_items.product_id', '=', 'products.id')
            ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->where('sales.tenant_id', $tenantId)
            ->whereNull('sales.deleted_at');
        if ($activeBranchId !== 'all') {
            $cogsQuery->where('sales.branch_id', $activeBranchId);
        }
        $totalCogs = (float) $cogsQuery->sum(DB::raw('sale_items.quantity * products.cost'));
            
        $expCombined = FinancialAccounting::combinedOperatingExpenses($tenantId, null, null, $activeBranchId);
        $payrollTotals = FinancialAccounting::payrollTotals($tenantId, null, null, $activeBranchId);
        $totalExpenses = $expCombined['total_operating_expenses'];
        $payrollExpenseAmount = $expCombined['effective_payroll_expense'];
        $salariesPayableAmount = $payrollTotals['salaries_payable'];
        $payrollStatutoryPayableAmount = $payrollTotals['statutory_payable'];
        $netProfit = $totalSales - $totalCogs - $totalExpenses;

        // 1.5 Debt Summaries
        $debtQuery = (clone $salesQuery)->where(function($q) {
            $q->where('payment_status', 'unpaid')->orWhere('payment_method', 'debt');
        });

        $totalOutstandingDebts = (float) (clone $debtQuery)->sum(DB::raw('total - amount_paid'));
        $debtorsCount = (clone $debtQuery)->count();
        $unpaidSales = (clone $debtQuery)->with('user', 'branch')->orderByDesc('created_at')->limit(5)->get();

        // 2. Alert lists
        $lowStockProducts = (clone $productsQuery)->whereColumn('quantity', '<=', 'low_stock_threshold')->orderBy('quantity')->get();

        // 3. Lists
        $recentSales = (clone $salesQuery)->with('user', 'branch')->orderByDesc('created_at')->limit(5)->get();
        $recentExpenses = (clone $expensesQuery)->with('user', 'branch')->orderByDesc('expense_date')->limit(5)->get();

        // 4. Statistics Groupings
        $topProductsQuery = DB::table('sale_items')
            ->join('products', 'sale_items.product_id', '=', 'products.id')
            ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->where('sales.tenant_id', $tenantId)
            ->whereNull('sales.deleted_at');
        if ($activeBranchId !== 'all') {
            $topProductsQuery->where('sales.branch_id', $activeBranchId);
        }
        $topProducts = $topProductsQuery->select('products.name', 'products.sku', DB::raw('SUM(sale_items.quantity) as total_qty'), DB::raw('SUM(sale_items.total) as total_revenue'))
            ->groupBy('sale_items.product_id', 'products.name', 'products.sku')
            ->orderByDesc('total_qty')
            ->limit(5)
            ->get();

        $topSellersQuery = DB::table('sales')
            ->join('users', 'sales.user_id', '=', 'users.id')
            ->where('sales.tenant_id', $tenantId)
            ->whereNull('sales.deleted_at');
        if ($activeBranchId !== 'all') {
            $topSellersQuery->where('sales.branch_id', $activeBranchId);
        }
        $topSellers = $topSellersQuery->select('users.name', DB::raw('COUNT(sales.id) as sales_count'), DB::raw('SUM(sales.total) as total_revenue'))
            ->groupBy('sales.user_id', 'users.name')
            ->orderByDesc('total_revenue')
            ->limit(5)
            ->get();

        // 5. Chart Metrics (Groupable by Days or Months)
        $trendOptions = [
            '7d'  => ['label' => 'Last 7 Days',   'subtitle' => 'Daily cumulative volume',   'unit' => 'day',   'count' => 7],
            '15d' => ['label' => 'Last 15 Days',  'subtitle' => 'Daily cumulative volume',   'unit' => 'day',   'count' => 15],
            '30d' => ['label' => 'Last 30 Days',  'subtitle' => 'Daily cumulative volume',   'unit' => 'day',   'count' => 30],
            '3m'  => ['label' => 'Last 3 Months', 'subtitle' => 'Monthly cumulative volume', 'unit' => 'month', 'count' => 3],
            '6m'  => ['label' => 'Last 6 Months', 'subtitle' => 'Monthly cumulative volume', 'unit' => 'month', 'count' => 6],
            '12m' => ['label' => 'Last 12 Months','subtitle' => 'Monthly cumulative volume', 'unit' => 'month', 'count' => 12],
        ];
        $trendRange = $request->query('trend_range', '15d');
        if (!isset($trendOptions[$trendRange])) {
            $trendRange = '15d';
        }
        $trendMeta = $trendOptions[$trendRange];
        $isMonthlyTrend = $trendMeta['unit'] === 'month';
        $trendStart = $isMonthlyTrend
            ? now()->startOfMonth()->subMonths($trendMeta['count'] - 1)
            : now()->startOfDay()->subDays($trendMeta['count'] - 1);

        $rawTrendSales = (clone $salesQuery)
            ->where('created_at', '>=', $trendStart)
            ->get(['created_at', 'total']);

        $bucketTotals = [];
        foreach ($rawTrendSales as $row) {
            $key = Carbon::parse($row->created_at)->format($isMonthlyTrend ? 'Y-m' : 'Y-m-d');
            $bucketTotals[$key] = ($bucketTotals[$key] ?? 0) + (float) $row->total;
        }

        $salesTrend = collect();
        for ($i = 0; $i < $trendMeta['count']; $i++) {
            $cursor = $isMonthlyTrend
                ? (clone $trendStart)->addMonths($i)
                : (clone $trendStart)->addDays($i);
            $key = $cursor->format($isMonthlyTrend ? 'Y-m' : 'Y-m-d');
            $label = $cursor->format($isMonthlyTrend ? 'M Y' : 'M d');
            $salesTrend->push([
                'date' => $label,
                'key' => $key,
                'total' => round($bucketTotals[$key] ?? 0, 2),
            ]);
        }

        $peakTrendIndex = null;
        $peakTrendPoint = null;
        $maxTrendVal = 0.0;
        foreach ($salesTrend as $idx => $pt) {
            if ((float) $pt['total'] > $maxTrendVal) {
                $maxTrendVal = (float) $pt['total'];
                $peakTrendIndex = $idx;
                $peakTrendPoint = $pt;
            }
        }

        if ($request->wantsJson()) {
            return response()->json([
                'trendRange' => $trendRange,
                'trendLabel' => $trendMeta['label'],
                'trendSubtitle' => $trendMeta['subtitle'],
                'salesTrend' => $salesTrend,
                'peakTrendIndex' => $peakTrendIndex,
                'peakTrendPoint' => $peakTrendPoint,
            ]);
        }

        // Peak Sales Day of Week across recorded sales
        $weekdayTotals = [];
        foreach ((clone $salesQuery)->get(['created_at', 'total']) as $sRow) {
            $dayName = Carbon::parse($sRow->created_at)->format('l');
            if (!isset($weekdayTotals[$dayName])) {
                $weekdayTotals[$dayName] = ['day' => $dayName, 'total' => 0.0, 'count' => 0];
            }
            $weekdayTotals[$dayName]['total'] += (float) $sRow->total;
            $weekdayTotals[$dayName]['count']++;
        }
        $peakWeekday = collect($weekdayTotals)->sortByDesc('total')->first();

        $yieldCorrelation = YieldCorrelationAnalyzer::analyze($tenantId, $activeBranchId);

        // Dine-In vs Takeaway breakdown
        $dineInQuery = (clone $salesQuery)->where(function ($q) {
            $q->where('order_type', 'dine_in')->orWhereNull('order_type');
        });
        $takeawayQuery = (clone $salesQuery)->where('order_type', 'takeaway');
        $dineInCount = (int) (clone $dineInQuery)->count();
        $dineInTotal = (float) (clone $dineInQuery)->sum('total');
        $takeawayCount = (int) (clone $takeawayQuery)->count();
        $takeawayTotal = (float) (clone $takeawayQuery)->sum('total');
        $orderTypeTotalCount = max(1, $dineInCount + $takeawayCount);
        $orderTypeStats = [
            'dine_in_count' => $dineInCount,
            'dine_in_total' => round($dineInTotal, 2),
            'dine_in_pct' => ($dineInCount + $takeawayCount) > 0 ? round(($dineInCount / $orderTypeTotalCount) * 100, 1) : 0.0,
            'takeaway_count' => $takeawayCount,
            'takeaway_total' => round($takeawayTotal, 2),
            'takeaway_pct' => ($dineInCount + $takeawayCount) > 0 ? round(($takeawayCount / $orderTypeTotalCount) * 100, 1) : 0.0,
        ];

        $categorySalesQuery = DB::table('sale_items')
            ->join('products', 'sale_items.product_id', '=', 'products.id')
            ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->where('sales.tenant_id', $tenantId)
            ->whereNull('sales.deleted_at');
        if ($activeBranchId !== 'all') {
            $categorySalesQuery->where('sales.branch_id', $activeBranchId);
        }
        $categorySales = $categorySalesQuery->select('products.category', DB::raw('SUM(sale_items.total) as total'))
            ->groupBy('products.category')
            ->get();

        return view('dashboard', compact(
            'baseCurrency',
            'totalSales',
            'todaySalesTotal',
            'todaySalesCount',
            'monthSalesTotal',
            'monthSalesCount',
            'totalCogs',
            'totalExpenses',
            'payrollExpenseAmount',
            'salariesPayableAmount',
            'payrollStatutoryPayableAmount',
            'netProfit',
            'totalOutstandingDebts',
            'debtorsCount',
            'unpaidSales',
            'lowStockProducts',
            'recentSales',
            'recentExpenses',
            'topProducts',
            'topSellers',
            'salesTrend',
            'trendRange',
            'trendOptions',
            'trendMeta',
            'peakWeekday',
            'peakTrendIndex',
            'peakTrendPoint',
            'yieldCorrelation',
            'orderTypeStats',
            'categorySales'
        ));
    }

    public function settleDebt(Sale $sale)
    {
        $sale->update([
            'payment_status' => 'paid',
            'amount_paid' => $sale->total,
            'change_amount' => 0.00
        ]);

        return back()->with('success', 'Debt for Sale #' . $sale->id . ' marked as fully settled.');
    }

    public function generateMathChallenge()
    {
        $n1 = rand(3, 19);
        $n2 = rand(2, 15);
        $op = rand(0, 1) === 1 ? '+' : '*';
        $ans = ($op === '+') ? ($n1 + $n2) : ($n1 * $n2);
        $question = "{$n1} " . ($op === '+' ? '+' : '×') . " {$n2}";
        $token = Crypt::encryptString(json_encode([
            'ans' => $ans,
            'time' => time(),
        ]));

        return response()->json([
            'success' => true,
            'question' => $question,
            'token' => $token,
            'expected' => $ans,
        ]);
    }

    public function softDelete(Request $request, Sale $sale)
    {
        if (auth()->user()->role !== 'admin') {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'error' => 'Permission denied. Only store administrators can delete transactions.'], 403);
            }
            return back()->withErrors(['error' => 'Permission denied. Only store administrators can delete transactions.']);
        }

        if ($sale->tenant_id !== auth()->user()->tenant_id) {
            abort(403, 'Unauthorized tenant access.');
        }

        if ($sale->trashed()) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'error' => 'Transaction #' . $sale->id . ' has already been soft-deleted.'], 422);
            }
            return back()->withErrors(['error' => 'Transaction #' . $sale->id . ' has already been soft-deleted.']);
        }

        $request->validate([
            'deletion_reason' => 'required|string|min:3|max:1000',
            'math_answer' => 'required|numeric',
            'math_challenge_token' => 'required|string',
        ], [
            'deletion_reason.required' => 'Please provide an audit reason explaining why this transaction is being deleted.',
            'deletion_reason.min' => 'The deletion reason must be at least 3 characters long.',
            'math_answer.required' => 'Math authentication is required to approve the deletion.',
        ]);

        // Math Authenticator validation
        try {
            $tokenData = json_decode(Crypt::decryptString($request->math_challenge_token), true);
            if (!isset($tokenData['ans']) || intval($request->math_answer) !== intval($tokenData['ans'])) {
                if ($request->ajax() || $request->wantsJson()) {
                    return response()->json(['success' => false, 'error' => 'Math authentication failed: Incorrect calculation answer. Please solve correctly to approve.'], 422);
                }
                return back()->withErrors(['math_answer' => 'Math authentication failed: Incorrect calculation answer. Please solve correctly to approve.'])->withInput();
            }
        } catch (\Exception $e) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'error' => 'Invalid or expired math authentication challenge token.'], 422);
            }
            return back()->withErrors(['math_answer' => 'Invalid or expired math authentication challenge. Please try again.'])->withInput();
        }

        DB::beginTransaction();
        try {
            // Restore inventory stock for each item sold in this transaction
            foreach ($sale->items as $item) {
                if ($item->product) {
                    $item->product->increment('quantity', $item->quantity);
                    InventoryLog::create([
                        'tenant_id' => $sale->tenant_id,
                        'branch_id' => $sale->branch_id,
                        'product_id' => $item->product_id,
                        'change_amount' => $item->quantity,
                        'type' => 'adjustment',
                        'description' => 'Stock restored: Sale #' . $sale->id . ' soft-deleted. Reason: ' . $request->deletion_reason,
                    ]);
                }
            }

            // Record audit reason and deleting admin user
            $sale->deletion_reason = $request->deletion_reason;
            $sale->deleted_by = auth()->id();
            $sale->save();

            // Soft-delete the sale record (preserves the row in DB with deleted_at timestamp)
            $sale->delete();

            DB::commit();

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Transaction #' . $sale->id . ' soft-deleted successfully. Record preserved in audit log.',
                    'sale_id' => $sale->id,
                ]);
            }

            return back()->with('success', 'Transaction #' . $sale->id . ' has been safely soft-deleted from active sales. The record is preserved in the database audit log with reason.');
        } catch (\Exception $e) {
            DB::rollBack();
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'error' => 'Failed to soft delete transaction: ' . $e->getMessage()], 500);
            }
            return back()->withErrors(['error' => 'Failed to soft delete transaction: ' . $e->getMessage()]);
        }
    }

    public function restoreSale(Request $request, $id)
    {
        if (auth()->user()->role !== 'admin') {
            abort(403, 'Only administrators can restore transactions.');
        }

        $sale = Sale::onlyTrashed()
            ->where('tenant_id', auth()->user()->tenant_id)
            ->findOrFail($id);

        DB::beginTransaction();
        try {
            // Deduct stock again as the sale is being re-activated
            foreach ($sale->items as $item) {
                if ($item->product) {
                    if ($item->product->quantity < $item->quantity) {
                        throw new \Exception('Insufficient inventory to restore Sale #' . $sale->id . ' (' . $item->product->name . ' has ' . $item->product->quantity . ' available, needs ' . $item->quantity . ').');
                    }
                    $item->product->decrement('quantity', $item->quantity);
                    InventoryLog::create([
                        'tenant_id' => $sale->tenant_id,
                        'branch_id' => $sale->branch_id,
                        'product_id' => $item->product_id,
                        'change_amount' => -$item->quantity,
                        'type' => 'sale',
                        'description' => 'Stock re-allocated: Sale #' . $sale->id . ' restored from soft-delete.',
                    ]);
                }
            }

            $sale->restore();
            $sale->deletion_reason = null;
            $sale->deleted_by = null;
            $sale->save();

            DB::commit();

            return back()->with('success', 'Transaction #' . $sale->id . ' restored successfully to active sales.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->withErrors(['error' => 'Failed to restore transaction: ' . $e->getMessage()]);
        }
    }


    public function reports(Request $request)
    {
        $tenantId = session('tenant_id') ?? auth()->user()?->tenant_id;
        $sellers = User::orderBy('name')->get();
        $serverNames = ServerAttribution::allServerNamesForTenant($tenantId);
        $categories = Product::select('category')->distinct()->orderBy('category')->pluck('category');
        $filterProducts = Product::where('tenant_id', $tenantId)->orderBy('name')->get(['id', 'name', 'category']);
        $productIdFilter = $request->filled('product_id') ? (int) $request->product_id : null;

        $sellerIdFilter = $request->filled('seller_id') ? (int) $request->seller_id : null;
        $filterSellerUser = $sellerIdFilter
            ? User::withoutGlobalScopes()->where('tenant_id', $tenantId)->find($sellerIdFilter)
            : null;
        $servedByFilter = trim((string) $request->query('served_by', '')) ?: null;

        $startDate = null;
        $endDate = null;

        // Period filter logic
        if ($request->filled('day')) {
            $startDate = Carbon::parse($request->day)->startOfDay();
            $endDate = Carbon::parse($request->day)->endOfDay();
        } elseif ($request->filled('month')) {
            $monthParts = explode('-', $request->month);
            if (count($monthParts) === 2) {
                $startDate = Carbon::create($monthParts[0], $monthParts[1], 1)->startOfMonth();
                $endDate = Carbon::create($monthParts[0], $monthParts[1], 1)->endOfMonth();
            }
        } elseif ($request->filled('period') && $request->period !== 'all') {
            $period = $request->period;
            if ($period === 'daily') {
                $startDate = Carbon::today()->startOfDay();
                $endDate = Carbon::today()->endOfDay();
            } elseif ($period === 'weekly') {
                $startDate = Carbon::now()->startOfWeek();
                $endDate = Carbon::now()->endOfWeek();
            } elseif ($period === 'monthly') {
                $startDate = Carbon::now()->startOfMonth();
                $endDate = Carbon::now()->endOfMonth();
            }
        }

        // 1. Sales query
        $transactionStatus = $request->get('transaction_status', 'active');
        if ($transactionStatus === 'deleted') {
            $salesQuery = Sale::onlyTrashed()->with('user', 'servedByUser', 'items.product', 'deletedByUser');
        } elseif ($transactionStatus === 'all') {
            $salesQuery = Sale::withTrashed()->with('user', 'servedByUser', 'items.product', 'deletedByUser');
        } else {
            $salesQuery = Sale::with('user', 'servedByUser', 'items.product', 'deletedByUser');
        }

        if ($startDate && $endDate) {
            $salesQuery->whereBetween('created_at', [$startDate, $endDate]);
        }
        if ($filterSellerUser) {
            ServerAttribution::applyUserAttributionFilter($salesQuery, $tenantId, $filterSellerUser, 'sales');
        } elseif ($sellerIdFilter) {
            $salesQuery->whereRaw('1 = 0');
        }
        if ($servedByFilter) {
            ServerAttribution::applyServedByFilter($salesQuery, $tenantId, $servedByFilter, 'sales');
        }
        if ($request->filled('receipt_search')) {
            $needle = trim((string) $request->receipt_search);
            $numericId = ltrim($needle, '#');
            $salesQuery->where(function ($q) use ($needle, $numericId) {
                $q->where('receipt_number', 'like', '%' . $needle . '%');
                if (ctype_digit($numericId)) {
                    $q->orWhere('id', (int) $numericId);
                }
            });
        }
        if ($productIdFilter) {
            $salesQuery->whereHas('items', function ($q) use ($productIdFilter) {
                $q->where('product_id', $productIdFilter);
            });
        }
        $sales = $salesQuery->orderByDesc('created_at')->get();

        // 2. Expenses query
        $expensesQuery = Expense::with('user');
        if ($startDate && $endDate) {
            $expensesQuery->whereBetween('expense_date', [$startDate, $endDate]);
        }
        if ($request->filled('seller_id')) {
            $expensesQuery->where('user_id', $request->seller_id);
        }
        $expenses = $expensesQuery->orderByDesc('expense_date')->get();

        // 3. Inventory Items Sold query
        $itemsQuery = SaleItem::query()
            ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->join('products', 'sale_items.product_id', '=', 'products.id')
            ->where('sales.tenant_id', $tenantId)
            ->whereNull('sales.deleted_at')
            ->select(
                'products.name as product_name',
                'products.sku as product_sku',
                'products.category as product_category',
                'products.cost as cost_price',
                DB::raw('SUM(sale_items.quantity) as total_qty'),
                DB::raw('SUM(sale_items.total) as total_revenue'),
                DB::raw('SUM(sale_items.quantity * products.cost) as total_cost')
            );
        if ($startDate && $endDate) {
            $itemsQuery->whereBetween('sales.created_at', [$startDate, $endDate]);
        }
        if ($filterSellerUser) {
            ServerAttribution::applyUserAttributionFilter($itemsQuery, $tenantId, $filterSellerUser, 'sales');
        } elseif ($sellerIdFilter) {
            $itemsQuery->whereRaw('1 = 0');
        }
        if ($servedByFilter) {
            ServerAttribution::applyServedByFilter($itemsQuery, $tenantId, $servedByFilter, 'sales');
        }
        if ($request->filled('category')) {
            $itemsQuery->where('products.category', $request->category);
        }
        $inventorySales = $itemsQuery->groupBy('sale_items.product_id', 'products.name', 'products.sku', 'products.category', 'products.cost')->orderByDesc('total_qty')->get();

        // 4. Balance Sheet values (cumulative as of now)
        $cashOnHand = (float) Sale::sum('total') - (float) Expense::sum('amount');
        $inventoryAssetValue = (float) Product::sum(DB::raw('quantity * cost'));
        $totalAssets = $cashOnHand + $inventoryAssetValue;
        $supplierLiabilities = (float) PurchaseOrder::where('status', 'pending')->sum('total_cost');
        $ownerEquity = $totalAssets - $supplierLiabilities;

        $balanceSheet = [
            'cash_on_hand' => $cashOnHand,
            'inventory_asset_value' => $inventoryAssetValue,
            'total_assets' => $totalAssets,
            'supplier_liabilities' => $supplierLiabilities,
            'owner_equity' => $ownerEquity
        ];

        // 5. Purchases Report
        $purchasesQuery = PurchaseOrder::query();
        if ($startDate && $endDate) {
            $purchasesQuery->whereBetween('created_at', [$startDate, $endDate]);
        }
        $purchases = $purchasesQuery->orderByDesc('created_at')->get();

        // 6. Attendance Report
        $attendanceQuery = \App\Models\Attendance::with('user');
        if ($startDate && $endDate) {
            $attendanceQuery->whereBetween('date', [$startDate->toDateString(), $endDate->toDateString()]);
        }
        if ($request->filled('seller_id')) {
            $attendanceQuery->where('user_id', $request->seller_id);
        }
        $attendances = $attendanceQuery->orderByDesc('date')->orderByDesc('check_in')->get();

        // 7. Payroll Report (includes tickets attributed via "Served by")
        $payroll = [];
        $staff = User::orderBy('name')->get();
        $profilesByUserId = EmployeePayrollProfile::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->get()
            ->keyBy('user_id');

        foreach ($staff as $user) {
            if ($user->role === 'superadmin') continue;

            $baseSalary = 800; // Cashier base
            if ($user->role === 'manager') {
                $baseSalary = 1800;
            } elseif ($user->role === 'admin') {
                $baseSalary = 3000;
            }

            $userSalesQuery = ServerAttribution::salesQueryForUser($tenantId, $user, $startDate, $endDate);
            $salesTotal = (float) (clone $userSalesQuery)->sum('total');
            $salesCount = (int) (clone $userSalesQuery)->count();
            $profile = $profilesByUserId->get($user->id);
            $commRate = $profile
                ? (float) $profile->commission_rate_percent
                : 0.0;
            $commission = round($salesTotal * ($commRate / 100), 2);

            $lateQuery = \App\Models\Attendance::where('user_id', $user->id)->where('status', 'late');
            if ($startDate && $endDate) {
                $lateQuery->whereBetween('date', [$startDate->toDateString(), $endDate->toDateString()]);
            }
            $lateCount = $lateQuery->count();
            $deductions = $lateCount * 10.00;

            $netSalary = $baseSalary + $commission - $deductions;

            $payroll[] = (object) [
                'user_id' => $user->id,
                'name' => $user->name,
                'role' => $user->role,
                'base_salary' => $baseSalary,
                'sales_count' => $salesCount,
                'sales_volume' => $salesTotal,
                'commission_rate' => $commRate,
                'commission' => $commission,
                'late_count' => $lateCount,
                'deductions' => $deductions,
                'net_salary' => $netSalary
            ];
        }

        // Append floor-only servers (waitresses assigned via "Served by" without a login user)
        $allStaffSummary = ServerAttribution::staffPerformanceSummary($tenantId, $startDate, $endDate);
        foreach ($allStaffSummary as $srv) {
            if ($srv->user_id !== null) {
                continue;
            }
            $payroll[] = (object) [
                'user_id' => null,
                'name' => $srv->staff_name,
                'role' => $srv->staff_role,
                'base_salary' => 0.0,
                'sales_count' => $srv->sales_count,
                'sales_volume' => $srv->total_revenue,
                'commission_rate' => $srv->commission_rate,
                'commission' => $srv->commission_earned,
                'late_count' => 0,
                'deductions' => 0.0,
                'net_salary' => $srv->commission_earned,
            ];
        }

        // 8. Tax Report
        $taxQuery = Sale::query();
        if ($startDate && $endDate) {
            $taxQuery->whereBetween('created_at', [$startDate, $endDate]);
        }
        $totalSalesTaxable = (float) $taxQuery->sum('subtotal');
        $totalTaxCollected = (float) $taxQuery->sum('tax');
        
        $taxReport = [
            'total_sales_taxable' => $totalSalesTaxable,
            'total_tax_collected' => $totalTaxCollected,
        ];

        // 9. Staff Sales Report (grouped by effective "Served by" ticket owner)
        $staffSalesReport = ServerAttribution::staffPerformanceSummary(
            $tenantId,
            $startDate,
            $endDate,
            $servedByFilter,
            $sellerIdFilter
        );

        // 10. Inventory Report
        $inventoryQuery = Product::query();
        if ($request->filled('category')) {
            $inventoryQuery->where('category', $request->category);
        }
        $inventory = $inventoryQuery->orderBy('name')->get();

        // Fetch all items for the legacy transaction list view (still filtering by category and seller/period)
        $legacyQuery = SaleItem::query()
            ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->join('products', 'sale_items.product_id', '=', 'products.id')
            ->join('users', 'sales.user_id', '=', 'users.id')
            ->where('sales.tenant_id', $tenantId)
            ->whereNull('sales.deleted_at')
            ->select(
                'sales.id as sale_id',
                'sales.created_at as sale_date',
                DB::raw("COALESCE(NULLIF(TRIM(sales.served_by_name), ''), users.name) as seller_name"),
                'sales.customer_name',
                'products.name as product_name',
                'products.category as product_category',
                'products.sku as product_sku',
                'sale_items.quantity',
                'sale_items.price as selling_price',
                'products.cost as cost_price',
                'sale_items.total as item_total',
                'sales.payment_method',
                'sales.currency_code'
            );

        if ($startDate && $endDate) {
            $legacyQuery->whereBetween('sales.created_at', [$startDate, $endDate]);
        }
        if ($request->filled('category')) {
            $legacyQuery->where('products.category', $request->category);
        }
        if ($filterSellerUser) {
            ServerAttribution::applyUserAttributionFilter($legacyQuery, $tenantId, $filterSellerUser, 'sales');
        } elseif ($sellerIdFilter) {
            $legacyQuery->whereRaw('1 = 0');
        }
        if ($servedByFilter) {
            ServerAttribution::applyServedByFilter($legacyQuery, $tenantId, $servedByFilter, 'sales');
        }

        $reportItems = $legacyQuery->orderByDesc('sales.created_at')->get();

        $debtorsQuery = Sale::with('user')
            ->where(function($q) {
                $q->where('payment_status', 'unpaid')->orWhere('payment_method', 'debt');
            });
        if ($startDate && $endDate) {
            $debtorsQuery->whereBetween('created_at', [$startDate, $endDate]);
        }
        if ($filterSellerUser) {
            ServerAttribution::applyUserAttributionFilter($debtorsQuery, $tenantId, $filterSellerUser, 'sales');
        }
        if ($servedByFilter) {
            ServerAttribution::applyServedByFilter($debtorsQuery, $tenantId, $servedByFilter, 'sales');
        }
        $debtorsSales = $debtorsQuery->orderByDesc('created_at')->get();
        $baseCurrency = Currency::activeForTenant();

        // 11. Trading, Profit & Loss Account (TPLA)
        $expCombined = FinancialAccounting::combinedOperatingExpenses($tenantId, $startDate, $endDate);
        $grossSalesRevenue = (float) $sales->sum('subtotal');
        $cogsTotal = (float) $inventorySales->sum('total_cost');
        $grossProfit = $grossSalesRevenue - $cogsTotal;
        $totalOperatingExpenses = $expCombined['total_operating_expenses'];
        $taxCollectedTotal = (float) $sales->sum('tax');
        $netProfitBeforeTax = $grossProfit - $totalOperatingExpenses;
        $netProfitAfterTax = $netProfitBeforeTax - $taxCollectedTotal;

        $tplaReport = [
            'has_activity' => ($sales->isNotEmpty() || $expenses->isNotEmpty() || $cogsTotal > 0 || $expCombined['effective_payroll_expense'] > 0),
            'gross_sales_revenue' => $grossSalesRevenue,
            'cogs_total' => $cogsTotal,
            'gross_profit' => $grossProfit,
            'store_non_salary_expenses' => $expCombined['non_salary_expenses'],
            'payroll_salaries_expense' => $expCombined['effective_payroll_expense'],
            'total_operating_expenses' => $totalOperatingExpenses,
            'tax_collected_total' => $taxCollectedTotal,
            'net_profit_before_tax' => $netProfitBeforeTax,
            'net_profit_after_tax' => $netProfitAfterTax,
        ];

        // 12. Corporate Balance Sheet Statement (includes Salaries Payable & Payroll Statutory Payables)
        $formalBalanceSheet = FinancialAccounting::balanceSheet($tenantId);

        return view('reports', compact(
            'baseCurrency', 'reportItems', 'sellers', 'serverNames', 'categories', 'filterProducts', 'sales', 'expenses', 
            'inventorySales', 'balanceSheet', 'purchases', 'attendances', 
            'payroll', 'taxReport', 'staffSalesReport', 'inventory', 'debtorsSales',
            'tplaReport', 'formalBalanceSheet'
        ));
    }

    public function exportBalanceSheet(Request $request)
    {
        if (!\Illuminate\Support\Facades\Gate::allows('view-financials')) {
            abort(403, 'Only owners or accountants can export the Balance Sheet.');
        }

        $tenant = auth()->user()->tenant;
        $tenantId = auth()->user()->tenant_id;
        $baseCurrency = Currency::activeForTenant($tenantId);
        $shopName = $tenant?->name ?: 'Retail Store';

        $bs = FinancialAccounting::balanceSheet($tenantId);

        $filename = preg_replace('/[^A-Za-z0-9_\-]/', '_', $shopName) . "_Balance_Sheet_" . date('Ymd_His') . ".csv";

        $headers = [
            "Content-type"        => "text/csv",
            "Content-Disposition" => "attachment; filename=$filename",
            "Pragma"              => "no-cache",
            "Cache-Control"       => "must-revalidate, post-check=0, pre-check=0",
            "Expires"             => "0"
        ];

        $callback = function() use ($shopName, $baseCurrency, $bs) {
            $file = fopen('php://output', 'w');
            
            fputcsv($file, [$shopName . ' - Balance Sheet']);
            fputcsv($file, ['Generated At', date('Y-m-d H:i:s')]);
            fputcsv($file, []);
            
            fputcsv($file, ['ASSETS', 'Amount (' . $baseCurrency->code . ')']);
            fputcsv($file, ['Cash on Hand (Sales minus Expenses & Disbursed Payroll)', number_format($bs['cash_on_hand'], 2)]);
            fputcsv($file, ['Customer Accounts Receivable (Debts)', number_format($bs['customer_debts_receivable'], 2)]);
            fputcsv($file, ['Inventory Valuation (Products cost in warehouse)', number_format($bs['inventory_valuation_cost'], 2)]);
            fputcsv($file, ['Staff Salary Advances Receivable', number_format($bs['salary_advances_receivable'] ?? 0, 2)]);
            fputcsv($file, ['TOTAL ASSETS', number_format($bs['total_current_assets'], 2)]);
            fputcsv($file, []);

            fputcsv($file, ['LIABILITIES & OWNER\'S EQUITY', 'Amount (' . $baseCurrency->code . ')']);
            fputcsv($file, ['Supplier Liabilities (Pending Purchase Orders)', number_format($bs['accounts_payable_suppliers'], 2)]);
            fputcsv($file, ['Sales Tax Payable (Government Liability)', number_format($bs['tax_payable_government'], 2)]);
            fputcsv($file, ['Salaries & Wages Payable (Unpaid Approved Runs)', number_format($bs['salaries_payable'], 2)]);
            fputcsv($file, ['Payroll Statutory Payables (PAYE / NSSF / SHIF / AHL)', number_format($bs['payroll_statutory_payable'], 2)]);
            fputcsv($file, ['Total Current Liabilities', number_format($bs['total_current_liabilities'], 2)]);
            fputcsv($file, ['Owner\'s Equity (Net Worth / Assets minus Liabilities)', number_format($bs['owners_equity'], 2)]);
            fputcsv($file, ['TOTAL LIABILITIES & EQUITY', number_format($bs['total_liabilities_and_equity'], 2)]);
            
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function exportCSV(Request $request)
    {
        $reportType = $request->query('report_type', 'sales_report');

        if (in_array($reportType, ['tpla', 'balance_sheet'], true) && !\Illuminate\Support\Facades\Gate::allows('view-financials')) {
            abort(403, 'Only owners or accountants can export financial statements.');
        }
        if ($reportType === 'payroll') {
            $u = auth()->user();
            $canPay = in_array($u->role, ['admin', 'accountant'], true) || ($u->role === 'manager' && ($u->tenant?->roleCan('manager', 'view_payroll') ?? false));
            if (!$canPay) {
                abort(403, 'You do not have permission to export payroll.');
            }
        }

        $startDate = null;
        $endDate = null;

        // Period filter logic
        if ($request->filled('day')) {
            $startDate = Carbon::parse($request->day)->startOfDay();
            $endDate = Carbon::parse($request->day)->endOfDay();
        } elseif ($request->filled('month')) {
            $monthParts = explode('-', $request->month);
            if (count($monthParts) === 2) {
                $startDate = Carbon::create($monthParts[0], $monthParts[1], 1)->startOfMonth();
                $endDate = Carbon::create($monthParts[0], $monthParts[1], 1)->endOfMonth();
            }
        } elseif ($request->filled('period') && $request->period !== 'all') {
            $period = $request->period;
            if ($period === 'daily') {
                $startDate = Carbon::today()->startOfDay();
                $endDate = Carbon::today()->endOfDay();
            } elseif ($period === 'weekly') {
                $startDate = Carbon::now()->startOfWeek();
                $endDate = Carbon::now()->endOfWeek();
            } elseif ($period === 'monthly') {
                $startDate = Carbon::now()->startOfMonth();
                $endDate = Carbon::now()->endOfMonth();
            }
        }

        $tenantId = session('tenant_id') ?? auth()->user()?->tenant_id;
        $sellerIdFilter = $request->filled('seller_id') ? (int) $request->seller_id : null;
        $filterSellerUser = $sellerIdFilter
            ? User::withoutGlobalScopes()->where('tenant_id', $tenantId)->find($sellerIdFilter)
            : null;
        $servedByFilter = trim((string) $request->query('served_by', '')) ?: null;

        $filename = "Luxeshop_" . ucfirst($reportType) . "_" . date('Ymd_His') . ".csv";
        $headers = [
            "Content-type"        => "text/csv",
            "Content-Disposition" => "attachment; filename=$filename",
            "Pragma"              => "no-cache",
            "Cache-Control"       => "must-revalidate, post-check=0, pre-check=0",
            "Expires"             => "0"
        ];

        $tenantObj = auth()->user()->tenant;
        $shopName = $tenantObj?->business_name ?: ($tenantObj?->name ?: 'Retail Store');
        $contactLine = trim(implode(' | ', array_filter([$tenantObj?->location, $tenantObj?->phone])));
        $periodLabel = ($startDate && $endDate)
            ? $startDate->toDateString() . ' to ' . $endDate->toDateString()
            : 'All Dates';
        $generatedAt = now()->format('Y-m-d H:i:s T');

        $callback = function() use ($reportType, $startDate, $endDate, $request, $tenantId, $sellerIdFilter, $filterSellerUser, $servedByFilter, $shopName, $contactLine, $periodLabel, $generatedAt) {
            $file = fopen('php://output', 'w');

            fputcsv($file, [$this->sanitizeCsvCell($shopName)]);
            if ($contactLine !== '') {
                fputcsv($file, [$this->sanitizeCsvCell($contactLine)]);
            }
            fputcsv($file, ['Report', strtoupper(str_replace('_', ' ', $reportType))]);
            fputcsv($file, ['Period', $periodLabel]);
            fputcsv($file, ['Generated At', $generatedAt]);
            fputcsv($file, []);

            if ($reportType === 'sales_report') {
                fputcsv($file, ['Sale ID', 'Date & Time', 'Served By / Ticket Owner', 'Rung By Cashier', 'Customer Name', 'Payment Method', 'Total Amount']);
                
                $query = Sale::with(['user', 'servedByUser']);
                if ($startDate && $endDate) $query->whereBetween('created_at', [$startDate, $endDate]);
                if ($filterSellerUser) {
                    ServerAttribution::applyUserAttributionFilter($query, $tenantId, $filterSellerUser, 'sales');
                } elseif ($sellerIdFilter) {
                    $query->whereRaw('1 = 0');
                }
                if ($servedByFilter) {
                    ServerAttribution::applyServedByFilter($query, $tenantId, $servedByFilter, 'sales');
                }
                
                foreach ($query->orderByDesc('created_at')->get() as $row) {
                    fputcsv($file, [
                        $row->receipt_number ?: ('#' . $row->id),
                        $row->created_at->format('Y-m-d H:i'),
                        $this->sanitizeCsvCell($row->effectiveServerName()),
                        $this->sanitizeCsvCell($row->user->name ?? 'System'),
                        $this->sanitizeCsvCell($row->customer_name ?: 'Walk-in Customer'),
                        strtoupper($row->payment_method),
                        number_format($row->total, 2)
                    ]);
                }
            } elseif ($reportType === 'item_wise_sales') {
                fputcsv($file, ['Product Item', 'SKU / Barcode', 'Category', 'Pieces Sold', 'Supplier Cost (COGS)', 'Gross Revenue', 'Gross Profit']);
                
                $query = SaleItem::query()
                    ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
                    ->join('products', 'sale_items.product_id', '=', 'products.id')
                    ->where('sales.tenant_id', $tenantId)
                    ->whereNull('sales.deleted_at')
                    ->select(
                        'products.name as product_name',
                        'products.sku as product_sku',
                        'products.category as product_category',
                        DB::raw('SUM(sale_items.quantity) as total_qty'),
                        DB::raw('SUM(sale_items.total) as total_revenue'),
                        DB::raw('SUM(sale_items.quantity * products.cost) as total_cost')
                    );
                if ($startDate && $endDate) $query->whereBetween('sales.created_at', [$startDate, $endDate]);
                if ($filterSellerUser) {
                    ServerAttribution::applyUserAttributionFilter($query, $tenantId, $filterSellerUser, 'sales');
                } elseif ($sellerIdFilter) {
                    $query->whereRaw('1 = 0');
                }
                if ($servedByFilter) {
                    ServerAttribution::applyServedByFilter($query, $tenantId, $servedByFilter, 'sales');
                }
                if ($request->filled('category')) $query->where('products.category', $request->category);
                
                $items = $query->groupBy('sale_items.product_id', 'products.name', 'products.sku', 'products.category', 'products.cost')->orderByDesc('total_qty')->get();
                foreach ($items as $row) {
                    fputcsv($file, [
                        $row->product_name,
                        $row->product_sku,
                        $row->product_category,
                        $row->total_qty . ' pieces',
                        number_format($row->total_cost, 2),
                        number_format($row->total_revenue, 2),
                        number_format($row->total_revenue - $row->total_cost, 2)
                    ]);
                }
            } elseif ($reportType === 'profit_loss') {
                $grossSales = (float) Sale::when($startDate && $endDate, fn($q) => $q->whereBetween('created_at', [$startDate, $endDate]))->sum('total');
                $cogsVal = (float) SaleItem::join('sales', 'sale_items.sale_id', '=', 'sales.id')
                    ->join('products', 'sale_items.product_id', '=', 'products.id')
                    ->where('sales.tenant_id', $tenantId)
                    ->whereNull('sales.deleted_at')
                    ->when($startDate && $endDate, fn($q) => $q->whereBetween('sales.created_at', [$startDate, $endDate]))
                    ->sum(DB::raw('sale_items.quantity * products.cost'));
                $grossProfit = $grossSales - $cogsVal;
                $operatingExpenses = (float) Expense::when($startDate && $endDate, fn($q) => $q->whereBetween('expense_date', [$startDate, $endDate]))->sum('amount');
                $netPAndL = $grossProfit - $operatingExpenses;

                fputcsv($file, ['Statement of Profit & Loss (P&L)']);
                fputcsv($file, ['Generated At', date('Y-m-d H:i:s')]);
                fputcsv($file, []);
                fputcsv($file, ['Metric', 'Amount (USD)']);
                fputcsv($file, ['Gross Sales Revenue', number_format($grossSales, 2)]);
                fputcsv($file, ['Cost of Goods Sold (COGS)', '-' . number_format($cogsVal, 2)]);
                fputcsv($file, ['Gross Operating Profit', number_format($grossProfit, 2)]);
                fputcsv($file, ['Operating Expenses', '-' . number_format($operatingExpenses, 2)]);
                fputcsv($file, ['Net Profit / Loss', number_format($netPAndL, 2)]);
            } elseif ($reportType === 'expense_report') {
                fputcsv($file, ['Expense Date', 'Logged By', 'Category', 'Description', 'Amount (USD)']);
                
                $query = Expense::with('user');
                if ($startDate && $endDate) $query->whereBetween('expense_date', [$startDate, $endDate]);
                if ($request->filled('seller_id')) $query->where('user_id', $request->seller_id);
                
                foreach ($query->orderByDesc('expense_date')->get() as $row) {
                    fputcsv($file, [
                        $row->expense_date,
                        $row->user->name ?? 'System',
                        $row->category,
                        $row->description,
                        number_format($row->amount, 2)
                    ]);
                }
            } elseif ($reportType === 'purchases_report') {
                fputcsv($file, ['PO Number', 'Created Date', 'Supplier', 'Status', 'Total Cost (USD)']);
                
                $query = PurchaseOrder::query();
                if ($startDate && $endDate) $query->whereBetween('created_at', [$startDate, $endDate]);
                
                foreach ($query->orderByDesc('created_at')->get() as $row) {
                    fputcsv($file, [
                        $row->po_number,
                        $row->created_at->format('Y-m-d'),
                        $row->supplier_name,
                        strtoupper($row->status),
                        number_format($row->total_cost, 2)
                    ]);
                }
            } elseif ($reportType === 'attendance_report') {
                fputcsv($file, ['Date', 'Staff Member', 'Check In Time', 'Clock-In Method', 'Shift Started', 'Check Out Time', 'Hours Worked', 'Shift Status']);
                
                $query = \App\Models\Attendance::with(['user', 'fingerprintTemplate']);
                if ($startDate && $endDate) $query->whereBetween('date', [$startDate->toDateString(), $endDate->toDateString()]);
                if ($request->filled('seller_id')) $query->where('user_id', $request->seller_id);
                
                foreach ($query->orderByDesc('date')->orderByDesc('check_in')->get() as $row) {
                    fputcsv($file, [
                        $row->date,
                        $row->user?->name ?? $row->fingerprintTemplate?->person_name ?? 'Staff',
                        $row->check_in,
                        $row->clock_in_method ? strtoupper($row->clock_in_method) : '-',
                        $row->shift_started_at ? $row->shift_started_at->format('H:i:s') : '-',
                        $row->check_out ?: '-',
                        $row->hours_worked !== null ? number_format($row->hours_worked, 2) : '-',
                        strtoupper($row->status)
                    ]);
                }
            } elseif ($reportType === 'payroll_report') {
                fputcsv($file, ['Employee / Server Name', 'Role', 'Base Salary', 'Sales Count', 'Sales Volume', 'Commission Rate (%)', 'Commission Earned', 'Late Checkins', 'Penalty Deductions', 'Net Pay']);
                
                $staff = User::orderBy('name')->get();
                $profilesByUserId = EmployeePayrollProfile::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->get()
                    ->keyBy('user_id');

                foreach ($staff as $user) {
                    if ($user->role === 'superadmin') continue;

                    $baseSalary = $user->role === 'manager' ? 1800 : ($user->role === 'admin' ? 3000 : 800);
                    $userSalesQuery = ServerAttribution::salesQueryForUser($tenantId, $user, $startDate, $endDate);
                    $salesTotal = (float) (clone $userSalesQuery)->sum('total');
                    $salesCount = (int) (clone $userSalesQuery)->count();
                    $profile = $profilesByUserId->get($user->id);
                    $commRate = ($profile && (float) $profile->commission_rate_percent > 0)
                        ? (float) $profile->commission_rate_percent
                        : 2.0;
                    $commission = round($salesTotal * ($commRate / 100), 2);

                    $lateQuery = \App\Models\Attendance::where('user_id', $user->id)->where('status', 'late');
                    if ($startDate && $endDate) $lateQuery->whereBetween('date', [$startDate->toDateString(), $endDate->toDateString()]);
                    $lateCount = $lateQuery->count();
                    $deductions = $lateCount * 10.00;
                    $netSalary = $baseSalary + $commission - $deductions;

                    fputcsv($file, [
                        $this->sanitizeCsvCell($user->name),
                        strtoupper($user->role),
                        number_format($baseSalary, 2),
                        $salesCount,
                        number_format($salesTotal, 2),
                        number_format($commRate, 2),
                        number_format($commission, 2),
                        $lateCount,
                        number_format($deductions, 2),
                        number_format($netSalary, 2)
                    ]);
                }

                foreach (ServerAttribution::staffPerformanceSummary($tenantId, $startDate, $endDate) as $srv) {
                    if ($srv->user_id !== null) continue;
                    fputcsv($file, [
                        $this->sanitizeCsvCell($srv->staff_name),
                        strtoupper($srv->staff_role),
                        number_format(0, 2),
                        $srv->sales_count,
                        number_format($srv->total_revenue, 2),
                        number_format($srv->commission_rate, 2),
                        number_format($srv->commission_earned, 2),
                        0,
                        number_format(0, 2),
                        number_format($srv->commission_earned, 2),
                    ]);
                }
            } elseif ($reportType === 'tax_report') {
                $taxQuery = Sale::query();
                if ($startDate && $endDate) $taxQuery->whereBetween('created_at', [$startDate, $endDate]);
                $subtotal = $taxQuery->sum('subtotal');
                $tax = $taxQuery->sum('tax');

                fputcsv($file, ['Sales Tax Collection Report']);
                fputcsv($file, []);
                fputcsv($file, ['Metric', 'Amount (USD)']);
                fputcsv($file, ['Total Taxable Sales Subtotal', number_format($subtotal, 2)]);
                fputcsv($file, ['General Tax Rate', '15.0%']);
                fputcsv($file, ['Total Sales Tax Collected', number_format($tax, 2)]);
            } elseif ($reportType === 'staff_sales') {
                fputcsv($file, ['Staff / Server Name', 'Role', 'Tickets Handled', 'Sales Volume', 'Commission Rate (%)', 'Commission Earned']);
                
                $staffList = ServerAttribution::staffPerformanceSummary(
                    $tenantId,
                    $startDate,
                    $endDate,
                    $servedByFilter,
                    $sellerIdFilter
                );
                
                foreach ($staffList as $row) {
                    fputcsv($file, [
                        $this->sanitizeCsvCell($row->staff_name),
                        strtoupper($row->staff_role),
                        $row->sales_count,
                        number_format($row->total_revenue, 2),
                        number_format($row->commission_rate, 2),
                        number_format($row->commission_earned, 2)
                    ]);
                }
            } elseif ($reportType === 'inventory_report') {
                fputcsv($file, ['Product Item', 'SKU / Barcode', 'Category', 'Remaining Quantity', 'Cost Price', 'Selling Price', 'Cost Valuation', 'Retail Valuation', 'Status']);
                
                $query = Product::query();
                if ($request->filled('category')) $query->where('category', $request->category);
                
                foreach ($query->orderBy('name')->get() as $row) {
                    $costVal = $row->quantity * $row->cost;
                    $priceVal = $row->quantity * $row->price;
                    $status = $row->quantity <= 0 ? 'OUT OF STOCK' : ($row->quantity <= $row->low_stock_threshold ? 'LOW STOCK' : 'IN STOCK');
                    
                    fputcsv($file, [
                        $row->name,
                        $row->sku,
                        $row->category,
                        $row->quantity . ' units',
                        number_format($row->cost, 2),
                        number_format($row->price, 2),
                        number_format($costVal, 2),
                        number_format($priceVal, 2),
                        $status
                    ]);
                }
            } elseif ($reportType === 'debtors_report') {
                fputcsv($file, ['Sale ID', 'Date & Time', 'Debtor Name', 'Customer Contact Phone', 'Cashier', 'Order Total', 'Amount Paid', 'Outstanding Debt Balance', 'Status']);
                
                $query = Sale::with('user')->where(function($q) {
                    $q->where('payment_status', 'unpaid')->orWhere('payment_method', 'debt');
                });
                if ($startDate && $endDate) $query->whereBetween('created_at', [$startDate, $endDate]);
                
                foreach ($query->orderByDesc('created_at')->get() as $row) {
                    $debtBalance = $row->total - $row->amount_paid;
                    fputcsv($file, [
                        $row->receipt_number ?: ('#' . $row->id),
                        $row->created_at->format('Y-m-d H:i'),
                        $row->customer_name ?: 'Unknown Debtor',
                        $row->customer_phone ?: 'N/A',
                        $row->user->name ?? 'System',
                        number_format($row->total, 2),
                        number_format($row->amount_paid, 2),
                        number_format($debtBalance, 2),
                        strtoupper($row->payment_status)
                    ]);
                }
            } elseif ($reportType === 'tpla_report') {
                $expCombined = FinancialAccounting::combinedOperatingExpenses($tenantId, $startDate, $endDate);
                $grossSales = (float) Sale::when($startDate && $endDate, fn($q) => $q->whereBetween('created_at', [$startDate, $endDate]))->sum('subtotal');
                $cogsVal = (float) SaleItem::join('sales', 'sale_items.sale_id', '=', 'sales.id')
                    ->join('products', 'sale_items.product_id', '=', 'products.id')
                    ->where('sales.tenant_id', $tenantId)
                    ->whereNull('sales.deleted_at')
                    ->when($startDate && $endDate, fn($q) => $q->whereBetween('sales.created_at', [$startDate, $endDate]))
                    ->sum(DB::raw('sale_items.quantity * products.cost'));
                $grossProfit = $grossSales - $cogsVal;
                $operatingExpenses = $expCombined['total_operating_expenses'];
                $taxCollected = (float) Sale::when($startDate && $endDate, fn($q) => $q->whereBetween('created_at', [$startDate, $endDate]))->sum('tax');
                $netBeforeTax = $grossProfit - $operatingExpenses;
                $netAfterTax = $netBeforeTax - $taxCollected;

                $shopName = auth()->user()?->tenant?->name ?? 'Store';
                $hasActivity = ($grossSales != 0.0 || $cogsVal != 0.0 || $operatingExpenses != 0.0 || $taxCollected != 0.0);

                fputcsv($file, [$shopName . ' - Trading, Profit & Loss Account (TPLA)']);
                fputcsv($file, ['Generated At', date('Y-m-d H:i:s')]);
                if (!$hasActivity) {
                    fputcsv($file, ['Status', 'No trading or operating activity recorded yet.']);
                }
                fputcsv($file, []);
                fputcsv($file, ['ACCOUNTING METRIC', 'AMOUNT']);
                fputcsv($file, ['Gross Sales Revenue (Subtotal)', $hasActivity ? number_format($grossSales, 2) : '']);
                fputcsv($file, ['Less: Cost of Goods Sold (COGS)', $hasActivity ? '-' . number_format($cogsVal, 2) : '']);
                fputcsv($file, ['GROSS TRADING PROFIT', $hasActivity ? number_format($grossProfit, 2) : '']);
                fputcsv($file, ['Less: Store Non-Salary Operating Expenses', $hasActivity ? '-' . number_format($expCombined['non_salary_expenses'], 2) : '']);
                fputcsv($file, ['Less: Salaries, Wages & Employer Payroll Expense', $hasActivity ? '-' . number_format($expCombined['effective_payroll_expense'], 2) : '']);
                fputcsv($file, ['Total Operating Expenses', $hasActivity ? '-' . number_format($operatingExpenses, 2) : '']);
                fputcsv($file, ['NET OPERATING PROFIT BEFORE TAX', $hasActivity ? number_format($netBeforeTax, 2) : '']);
                fputcsv($file, ['Less: Sales Tax Collected / Liability', $hasActivity ? '-' . number_format($taxCollected, 2) : '']);
                fputcsv($file, ['NET PROFIT AFTER TAX (RETAINED)', $hasActivity ? number_format($netAfterTax, 2) : '']);
            } elseif ($reportType === 'balance_sheet_report' || $reportType === 'balance_sheet') {
                $bs = FinancialAccounting::balanceSheet($tenantId);

                fputcsv($file, ['Corporate Balance Sheet Statement']);
                fputcsv($file, ['Generated At', date('Y-m-d H:i:s')]);
                fputcsv($file, []);
                fputcsv($file, ['CURRENT ASSETS', 'AMOUNT']);
                fputcsv($file, ['Cash & Cash Equivalents', number_format($bs['cash_on_hand'], 2)]);
                fputcsv($file, ['Customer Accounts Receivable (Debts)', number_format($bs['customer_debts_receivable'], 2)]);
                fputcsv($file, ['Inventory Asset Valuation (Warehouse)', number_format($bs['inventory_valuation_cost'], 2)]);
                fputcsv($file, ['Staff Salary Advances Receivable', number_format($bs['salary_advances_receivable'] ?? 0, 2)]);
                fputcsv($file, ['TOTAL CURRENT ASSETS', number_format($bs['total_current_assets'], 2)]);
                fputcsv($file, []);
                fputcsv($file, ['LIABILITIES & OWNER EQUITY', 'AMOUNT']);
                fputcsv($file, ['Accounts Payable (Supplier POs)', number_format($bs['accounts_payable_suppliers'], 2)]);
                fputcsv($file, ['Sales Tax Payable (Government Liability)', number_format($bs['tax_payable_government'], 2)]);
                fputcsv($file, ['Salaries & Wages Payable (Unpaid Payroll Runs)', number_format($bs['salaries_payable'], 2)]);
                fputcsv($file, ['Payroll Statutory Payables (PAYE / NSSF / SHIF / AHL)', number_format($bs['payroll_statutory_payable'], 2)]);
                fputcsv($file, ['Total Liabilities', number_format($bs['total_current_liabilities'], 2)]);
                fputcsv($file, ['Owner Equity & Retained Capital', number_format($bs['owners_equity'], 2)]);
                fputcsv($file, ['TOTAL LIABILITIES & EQUITY', number_format($bs['total_liabilities_and_equity'], 2)]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function cashierDashboard()
    {
        $tenantId = session('tenant_id') ?? auth()->user()?->tenant_id;
        $baseCurrency = Currency::activeForTenant();
        $today = Carbon::today();

        // 1. Today's Total Store Metrics
        $todayStoreSales = (float) Sale::whereDate('created_at', $today)->sum('total');
        $todayStoreTransactions = Sale::whereDate('created_at', $today)->count();

        // 2. Cashier's Personal Today Metrics
        $user = auth()->user();
        $todayCashierSales = (float) Sale::where('user_id', $user->id)->whereDate('created_at', $today)->sum('total');
        $todayCashierTransactions = Sale::where('user_id', $user->id)->whereDate('created_at', $today)->count();

        // 3. Payment Methods Breakdown Today
        $paymentBreakdown = Sale::whereDate('created_at', $today)
            ->select('payment_method', DB::raw('SUM(total) as total_amount'), DB::raw('COUNT(*) as count'))
            ->groupBy('payment_method')
            ->get()
            ->keyBy('payment_method');

        // 4. Best Selling Products Today
        $bestSellingToday = DB::table('sale_items')
            ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->join('products', 'sale_items.product_id', '=', 'products.id')
            ->where('sales.tenant_id', $tenantId)
            ->whereDate('sales.created_at', $today)
            ->whereNull('sales.deleted_at')
            ->select('products.name', 'products.sku', 'products.price', DB::raw('SUM(sale_items.quantity) as total_qty'), DB::raw('SUM(sale_items.total) as total_revenue'))
            ->groupBy('sale_items.product_id', 'products.name', 'products.sku', 'products.price')
            ->orderByDesc('total_qty')
            ->limit(5)
            ->get();

        // Fallback to top products overall if no sales today yet
        if ($bestSellingToday->isEmpty()) {
            $bestSellingToday = DB::table('sale_items')
                ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
                ->join('products', 'sale_items.product_id', '=', 'products.id')
                ->where('sales.tenant_id', $tenantId)
                ->whereNull('sales.deleted_at')
                ->select('products.name', 'products.sku', 'products.price', DB::raw('SUM(sale_items.quantity) as total_qty'), DB::raw('SUM(sale_items.total) as total_revenue'))
                ->groupBy('sale_items.product_id', 'products.name', 'products.sku', 'products.price')
                ->orderByDesc('total_qty')
                ->limit(5)
                ->get();
        }

        // 5. Recent Sales by Current Cashier Today
        $recentCashierSales = Sale::with('items.product')
            ->where('user_id', $user->id)
            ->whereDate('created_at', $today)
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();

        return view('cashier.dashboard', compact(
            'baseCurrency',
            'todayStoreSales',
            'todayStoreTransactions',
            'todayCashierSales',
            'todayCashierTransactions',
            'paymentBreakdown',
            'bestSellingToday',
            'recentCashierSales'
        ));
    }

    public function exportPDF(Request $request)
    {
        $reportType = (string) $request->query('report_type', 'sales_report');

        if (in_array($reportType, ['tpla', 'balance_sheet'], true) && !\Illuminate\Support\Facades\Gate::allows('view-financials')) {
            abort(403, 'Only owners or accountants can export financial statements.');
        }
        if ($reportType === 'payroll_report' || $reportType === 'payroll') {
            $u = auth()->user();
            $canPay = in_array($u->role, ['admin', 'accountant'], true) || ($u->role === 'manager' && ($u->tenant?->roleCan('manager', 'view_payroll') ?? false));
            if (!$canPay) {
                abort(403, 'You do not have permission to export payroll.');
            }
        }

        $startDate = null;
        $endDate = null;
        if ($request->filled('day')) {
            $startDate = Carbon::parse($request->day)->startOfDay();
            $endDate = Carbon::parse($request->day)->endOfDay();
        } elseif ($request->filled('month')) {
            $monthParts = explode('-', $request->month);
            if (count($monthParts) === 2) {
                $startDate = Carbon::create($monthParts[0], $monthParts[1], 1)->startOfMonth();
                $endDate = Carbon::create($monthParts[0], $monthParts[1], 1)->endOfMonth();
            }
        } elseif ($request->filled('period') && $request->period !== 'all') {
            if ($request->period === 'daily') {
                $startDate = Carbon::today()->startOfDay();
                $endDate = Carbon::today()->endOfDay();
            } elseif ($request->period === 'weekly') {
                $startDate = Carbon::now()->startOfWeek();
                $endDate = Carbon::now()->endOfWeek();
            } elseif ($request->period === 'monthly') {
                $startDate = Carbon::now()->startOfMonth();
                $endDate = Carbon::now()->endOfMonth();
            }
        }

        $user = auth()->user();
        $tenant = $user->tenant;
        $tenantId = (int) $user->tenant_id;
        $baseCurrency = Currency::activeForTenant($tenantId);
        $sym = $baseCurrency?->symbol ?? 'UGX';

        $meta = [
            'business_name' => $tenant?->business_name ?: ($tenant?->name ?: 'Retail Store'),
            'location' => $tenant?->location ?? '',
            'phone' => $tenant?->phone ?? '',
            'logo_path' => $tenant?->logo,
            'period_label' => ($startDate && $endDate) ? $startDate->toDateString() . ' to ' . $endDate->toDateString() : 'All Dates',
            'generated_at' => now()->format('Y-m-d H:i:s T'),
            'prepared_by' => $user->name,
        ];

        $sellerIdFilter = $request->filled('seller_id') ? (int) $request->seller_id : null;
        $filterSellerUser = $sellerIdFilter
            ? User::withoutGlobalScopes()->where('tenant_id', $tenantId)->find($sellerIdFilter)
            : null;
        $servedByFilter = trim((string) $request->query('served_by', '')) ?: null;

        $title = strtoupper(str_replace('_', ' ', $reportType)) . ' REPORT';
        $columns = [];
        $rows = [];
        $summaryCards = [];

        if ($reportType === 'sales_report') {
            $title = 'Sales Transactions Report';
            $columns = [
                ['label' => 'Receipt #', 'width' => 115.0, 'align' => 'left'],
                ['label' => 'Date & Time', 'width' => 105.0, 'align' => 'left'],
                ['label' => 'Served By', 'width' => 120.0, 'align' => 'left'],
                ['label' => 'Rung By', 'width' => 120.0, 'align' => 'left'],
                ['label' => 'Customer', 'width' => 120.0, 'align' => 'left'],
                ['label' => 'Method', 'width' => 78.0, 'align' => 'center'],
                ['label' => 'Total (' . $sym . ')', 'width' => 120.0, 'align' => 'right'],
            ];
            $q = Sale::with(['user', 'servedByUser']);
            if ($startDate && $endDate) {
                $q->whereBetween('created_at', [$startDate, $endDate]);
            }
            if ($filterSellerUser) {
                ServerAttribution::applyUserAttributionFilter($q, $tenantId, $filterSellerUser, 'sales');
            }
            if ($servedByFilter) {
                ServerAttribution::applyServedByFilter($q, $tenantId, $servedByFilter, 'sales');
            }
            $list = $q->orderByDesc('created_at')->limit(500)->get();
            foreach ($list as $s) {
                $rows[] = [
                    $s->receipt_number ?: ('#' . $s->id),
                    $s->created_at?->format('Y-m-d H:i') ?? '-',
                    $s->effectiveServerName(),
                    $s->user?->name ?? 'System',
                    $s->customer_name ?: 'Walk-in',
                    strtoupper((string) $s->payment_method),
                    number_format((float) $s->total, 2),
                ];
            }
            $summaryCards = [
                ['label' => 'Transactions', 'value' => (string) $list->count()],
                ['label' => 'Total Revenue', 'value' => $sym . ' ' . number_format((float) $list->sum('total'), 2)],
            ];
        } elseif ($reportType === 'balance_sheet' || $reportType === 'balance_sheet_report') {
            $title = 'Corporate Balance Sheet Statement';
            $bs = FinancialAccounting::balanceSheet($tenantId);
            $columns = [
                ['label' => 'Section', 'width' => 160.0, 'align' => 'left'],
                ['label' => 'Account / Line Item', 'width' => 448.0, 'align' => 'left'],
                ['label' => 'Amount (' . $sym . ')', 'width' => 170.0, 'align' => 'right'],
            ];
            $rows = [
                ['ASSETS', 'Cash & Cash Equivalents', number_format($bs['cash_on_hand'], 2)],
                ['ASSETS', 'Customer Accounts Receivable (Debts)', number_format($bs['customer_debts_receivable'], 2)],
                ['ASSETS', 'Warehouse Inventory Asset Valuation', number_format($bs['inventory_valuation_cost'], 2)],
                ['ASSETS', 'Staff Salary Advances Receivable', number_format($bs['salary_advances_receivable'] ?? 0, 2)],
                ['TOTAL ASSETS', 'Total Current Assets', number_format($bs['total_current_assets'], 2)],
                ['LIABILITIES', 'Accounts Payable (Supplier POs)', number_format($bs['accounts_payable_suppliers'], 2)],
                ['LIABILITIES', 'Sales Tax Payable (Government)', number_format($bs['tax_payable_government'], 2)],
                ['LIABILITIES', 'Salaries & Wages Payable', number_format($bs['salaries_payable'], 2)],
                ['LIABILITIES', 'Payroll Statutory Payables (PAYE/NSSF/SHIF/AHL)', number_format($bs['payroll_statutory_payable'], 2)],
                ['TOTAL LIABILITIES', 'Total Current Liabilities', number_format($bs['total_current_liabilities'], 2)],
                ['EQUITY', 'Owner\'s Equity & Retained Capital', number_format($bs['owners_equity'], 2)],
                ['TOTAL L & E', 'Total Liabilities & Equity', number_format($bs['total_liabilities_and_equity'], 2)],
            ];
        } elseif ($reportType === 'tpla' || $reportType === 'tpla_report') {
            $title = 'Trading, Profit & Loss Account (TPLA)';
            $sq = Sale::query();
            $cq = DB::table('sale_items')->join('products', 'sale_items.product_id', '=', 'products.id')->join('sales', 'sale_items.sale_id', '=', 'sales.id')->where('sales.tenant_id', $tenantId)->whereNull('sales.deleted_at');
            if ($startDate && $endDate) {
                $sq->whereBetween('created_at', [$startDate, $endDate]);
                $cq->whereBetween('sales.created_at', [$startDate, $endDate]);
            }
            $rev = (float) (clone $sq)->sum('total');
            $tax = (float) (clone $sq)->sum('tax');
            $cogs = (float) $cq->sum(DB::raw('sale_items.quantity * products.cost'));
            $exp = FinancialAccounting::combinedOperatingExpenses($tenantId, $startDate, $endDate);
            $gp = $rev - $cogs;
            $npbt = $gp - $exp['total_operating_expenses'];
            $npat = $npbt - $tax;
            $columns = [
                ['label' => 'Section', 'width' => 180.0, 'align' => 'left'],
                ['label' => 'Line Item', 'width' => 428.0, 'align' => 'left'],
                ['label' => 'Amount (' . $sym . ')', 'width' => 170.0, 'align' => 'right'],
            ];
            $rows = [
                ['TRADING', 'Sales Revenue', number_format($rev, 2)],
                ['TRADING', 'Less: Cost of Goods Sold (COGS)', '-' . number_format($cogs, 2)],
                ['TRADING', 'GROSS PROFIT', number_format($gp, 2)],
                ['P&L', 'Less: Store Non-Salary Operating Expenses', '-' . number_format($exp['non_salary_expenses'], 2)],
                ['P&L', 'Less: Salaries, Wages & Employer Payroll Expense', '-' . number_format($exp['effective_payroll_expense'], 2)],
                ['P&L', 'NET OPERATING PROFIT BEFORE TAX', number_format($npbt, 2)],
                ['TAX', 'Less: Sales Tax Collections', '-' . number_format($tax, 2)],
                ['NET', 'NET PROFIT AFTER TAX (RETAINED EARNINGS)', number_format($npat, 2)],
            ];
        } elseif ($reportType === 'staff_sales') {
            $title = 'Staff & Waitress Sales Performance Report';
            $columns = [
                ['label' => 'Staff Member', 'width' => 220.0, 'align' => 'left'],
                ['label' => 'Role', 'width' => 120.0, 'align' => 'center'],
                ['label' => 'Tickets', 'width' => 98.0, 'align' => 'right'],
                ['label' => 'Revenue (' . $sym . ')', 'width' => 130.0, 'align' => 'right'],
                ['label' => 'Comm %', 'width' => 90.0, 'align' => 'right'],
                ['label' => 'Commission (' . $sym . ')', 'width' => 120.0, 'align' => 'right'],
            ];
            foreach (ServerAttribution::staffPerformanceSummary($tenantId, $startDate, $endDate) as $srv) {
                $rows[] = [
                    $srv->staff_name,
                    strtoupper((string) $srv->staff_role),
                    (string) $srv->sales_count,
                    number_format((float) $srv->total_revenue, 2),
                    number_format((float) $srv->commission_rate, 1) . '%',
                    number_format((float) $srv->commission_earned, 2),
                ];
            }
        } elseif ($reportType === 'expense_report') {
            $title = 'Operating Expenses Report';
            $columns = [
                ['label' => 'Date', 'width' => 100.0, 'align' => 'left'],
                ['label' => 'Category', 'width' => 140.0, 'align' => 'left'],
                ['label' => 'Description', 'width' => 288.0, 'align' => 'left'],
                ['label' => 'Logged By', 'width' => 130.0, 'align' => 'left'],
                ['label' => 'Amount (' . $sym . ')', 'width' => 120.0, 'align' => 'right'],
            ];
            $eq = Expense::with('user');
            if ($startDate && $endDate) {
                $eq->whereBetween('expense_date', [$startDate->toDateString(), $endDate->toDateString()]);
            }
            $list = $eq->orderByDesc('expense_date')->limit(500)->get();
            foreach ($list as $e) {
                $rows[] = [
                    (string) $e->expense_date,
                    ucfirst((string) $e->category),
                    (string) $e->description,
                    $e->user?->name ?? 'System',
                    number_format((float) $e->amount, 2),
                ];
            }
        } elseif ($reportType === 'inventory_report') {
            $title = 'Inventory Valuation & Stock Report';
            $columns = [
                ['label' => 'Product', 'width' => 228.0, 'align' => 'left'],
                ['label' => 'SKU', 'width' => 110.0, 'align' => 'left'],
                ['label' => 'In Stock', 'width' => 80.0, 'align' => 'right'],
                ['label' => 'Cost (' . $sym . ')', 'width' => 110.0, 'align' => 'right'],
                ['label' => 'Price (' . $sym . ')', 'width' => 110.0, 'align' => 'right'],
                ['label' => 'Cost Value (' . $sym . ')', 'width' => 140.0, 'align' => 'right'],
            ];
            foreach (Product::orderBy('name')->get() as $p) {
                $rows[] = [
                    $p->name,
                    (string) $p->sku,
                    (string) $p->quantity,
                    number_format((float) $p->cost, 2),
                    number_format((float) $p->price, 2),
                    number_format((float) ($p->quantity * $p->cost), 2),
                ];
            }
        } else {
            // Default / other report types fallback to item-wise sales summary
            $title = ucwords(str_replace('_', ' ', $reportType));
            $columns = [
                ['label' => 'Product', 'width' => 268.0, 'align' => 'left'],
                ['label' => 'SKU', 'width' => 120.0, 'align' => 'left'],
                ['label' => 'Qty Sold', 'width' => 100.0, 'align' => 'right'],
                ['label' => 'COGS (' . $sym . ')', 'width' => 140.0, 'align' => 'right'],
                ['label' => 'Revenue (' . $sym . ')', 'width' => 150.0, 'align' => 'right'],
            ];
            $iq = SaleItem::query()
                ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
                ->join('products', 'sale_items.product_id', '=', 'products.id')
                ->where('sales.tenant_id', $tenantId)
                ->whereNull('sales.deleted_at');
            if ($startDate && $endDate) {
                $iq->whereBetween('sales.created_at', [$startDate, $endDate]);
            }
            $items = $iq->select('products.name', 'products.sku', DB::raw('SUM(sale_items.quantity) as total_qty'), DB::raw('SUM(sale_items.quantity * products.cost) as total_cogs'), DB::raw('SUM(sale_items.total) as total_revenue'))
                ->groupBy('sale_items.product_id', 'products.name', 'products.sku')
                ->orderByDesc('total_revenue')
                ->get();
            foreach ($items as $it) {
                $rows[] = [
                    $it->name,
                    (string) $it->sku,
                    (string) $it->total_qty,
                    number_format((float) $it->total_cogs, 2),
                    number_format((float) $it->total_revenue, 2),
                ];
            }
        }

        $pdfBytes = ReportPdfBuilder::build($title, $columns, $rows, $meta, $summaryCards);
        $filename = preg_replace('/[^A-Za-z0-9_\-]/', '_', $meta['business_name']) . '_' . $reportType . '_' . date('Ymd_His') . '.pdf';

        return response($pdfBytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    private function sanitizeCsvCell(mixed $value): string
    {
        $str = (string) ($value ?? '');
        if ($str === '' || $str === '-' || is_numeric($str)) {
            return $str;
        }

        if (preg_match('/^[\s]*[=+\-@\t\r]/', $str)) {
            return "'" . $str;
        }

        return $str;
    }
}
