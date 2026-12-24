<?php

namespace App\Support;

use App\Models\DeliveryLine;
use App\Models\Depletion;
use App\Models\Expense;
use App\Models\Ingredient;
use App\Models\MenuRecipe;
use App\Models\RestaurantOrderItem;
use App\Models\Sale;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class YieldCorrelationAnalyzer
{
    public static function analyze(int $tenantId, $activeBranchId = 'all', int $days = 30): array
    {
        $since = Carbon::now()->subDays($days)->startOfDay();

        $ingredients = Ingredient::where('tenant_id', $tenantId)
            ->orderBy('name')
            ->get();

        $recipesByIngredient = MenuRecipe::where('tenant_id', $tenantId)
            ->with('menuItem')
            ->get()
            ->groupBy('ingredient_id');

        // 30-day deliveries per ingredient
        $deliveriesByIngredient = DB::table('delivery_lines')
            ->join('deliveries', 'delivery_lines.delivery_id', '=', 'deliveries.id')
            ->where('deliveries.tenant_id', $tenantId)
            ->where('deliveries.received_at', '>=', $since)
            ->where('delivery_lines.accepted', true)
            ->selectRaw('delivery_lines.ingredient_id, SUM(delivery_lines.qty) as total_qty')
            ->groupBy('delivery_lines.ingredient_id')
            ->pluck('total_qty', 'ingredient_id');

        // 30-day depletions per ingredient
        $depletionsByIngredient = Depletion::where('tenant_id', $tenantId)
            ->where('depleted_at', '>=', $since)
            ->selectRaw('ingredient_id, SUM(qty) as total_qty')
            ->groupBy('ingredient_id')
            ->pluck('total_qty', 'ingredient_id');

        // 30-day restaurant order items per menu_item_id
        $orderItemsByMenu = RestaurantOrderItem::query()
            ->join('restaurant_orders', 'restaurant_order_items.order_id', '=', 'restaurant_orders.id')
            ->where('restaurant_orders.tenant_id', $tenantId)
            ->where('restaurant_orders.created_at', '>=', $since)
            ->whereIn('restaurant_orders.status', ['open', 'sent', 'paid', 'charged_to_room'])
            ->selectRaw('restaurant_order_items.menu_item_id, SUM(restaurant_order_items.quantity) as qty_sold, SUM((restaurant_order_items.unit_price + COALESCE(restaurant_order_items.modifiers_total, 0)) * restaurant_order_items.quantity) as revenue')
            ->groupBy('restaurant_order_items.menu_item_id')
            ->get()
            ->keyBy('menu_item_id');

        // 30-day expenses (for matching keyword expenses like "meat", "goat", etc.)
        $expensesQuery = Expense::where('tenant_id', $tenantId)
            ->where('expense_date', '>=', $since->toDateString());
        if ($activeBranchId !== 'all') {
            $expensesQuery->where('branch_id', $activeBranchId);
        }
        $expenses = $expensesQuery->get(['category', 'description', 'amount']);

        $ingredientRows = [];
        $totalRawSpend = 0.0;
        $totalLinkedRevenue = 0.0;
        $flaggedCount = 0;

        foreach ($ingredients as $ing) {
            $recipes = $recipesByIngredient->get($ing->id, collect());
            $deliveredQty = (float) ($deliveriesByIngredient[$ing->id] ?? 0);
            $depletedQty = (float) ($depletionsByIngredient[$ing->id] ?? 0);

            // Also match direct expenses mentioning this ingredient's name
            $ingLower = mb_strtolower(trim($ing->name));
            $matchingExpenseTotal = (float) $expenses->filter(function ($exp) use ($ingLower) {
                $hay = mb_strtolower(trim(($exp->category ?? '') . ' ' . ($exp->description ?? '')));
                return $ingLower !== '' && str_contains($hay, $ingLower);
            })->sum('amount');

            $rawQtyRef = $deliveredQty > 0 ? $deliveredQty : $depletedQty;
            $rawCost = $matchingExpenseTotal > 0
                ? $matchingExpenseTotal
                : round($rawQtyRef * (float) $ing->cost_per_unit, 2);

            if ($recipes->isEmpty() && $rawCost <= 0 && $depletedQty <= 0) {
                continue;
            }

            $expectedPortions = 0.0;
            $actualPortionsSold = 0.0;
            $linkedRevenue = 0.0;
            $dishNames = [];

            foreach ($recipes as $recipe) {
                $dish = $recipe->menuItem;
                if ($dish) {
                    $dishNames[] = $dish->name;
                    $sold = $orderItemsByMenu->get($dish->id);
                    if ($sold) {
                        $actualPortionsSold += (float) $sold->qty_sold;
                        $linkedRevenue += (float) $sold->revenue;
                    }
                }
                $qtyPerYield = (float) $recipe->quantity_required;
                $yieldPortions = max(1, (int) ($recipe->yield_portions ?? 1));
                if ($rawQtyRef > 0 && $qtyPerYield > 0) {
                    $expectedPortions += ($rawQtyRef / $qtyPerYield) * $yieldPortions;
                }
            }

            $marginPct = $linkedRevenue > 0
                ? round((($linkedRevenue - $rawCost) / $linkedRevenue) * 100, 1)
                : ($rawCost > 0 ? -100.0 : 0.0);
            $costToRevPct = $linkedRevenue > 0
                ? round(($rawCost / $linkedRevenue) * 100, 1)
                : ($rawCost > 0 ? 100.0 : 0.0);

            if ($rawCost > 0 && $linkedRevenue <= 0) {
                $status = 'leakage';
                $verdict = 'Leakage / Unbilled';
                $flaggedCount++;
            } elseif ($rawCost > $linkedRevenue && $linkedRevenue > 0) {
                $status = 'leakage';
                $verdict = 'Loss / Over-Costed';
                $flaggedCount++;
            } elseif ($linkedRevenue > 0 && $costToRevPct > 55) {
                $status = 'squeeze';
                $verdict = 'Margin Squeeze';
                $flaggedCount++;
            } elseif ($linkedRevenue > 0) {
                $status = 'healthy';
                $verdict = 'Healthy Correlation';
            } else {
                $status = 'idle';
                $verdict = 'No Activity (30d)';
            }

            $totalRawSpend += $rawCost;
            $totalLinkedRevenue += $linkedRevenue;

            $ingredientRows[] = [
                'ingredient_name' => $ing->name,
                'unit' => $ing->unit,
                'raw_qty_in' => round($rawQtyRef, 2),
                'raw_cost_ugx' => round($rawCost, 2),
                'expected_portions' => round($expectedPortions, 1),
                'actual_portions_sold' => round($actualPortionsSold, 1),
                'revenue_ugx' => round($linkedRevenue, 2),
                'margin_pct' => $marginPct,
                'cost_to_revenue_pct' => $costToRevPct,
                'status' => $status,
                'verdict_label' => $verdict,
                'linked_dishes' => implode(', ', array_unique($dishNames)) ?: 'No recipe linked',
            ];
        }

        // General Expense-Category vs 30-Day Sales Revenue Correlation
        $sales30dQuery = Sale::where('tenant_id', $tenantId)
            ->where('created_at', '>=', $since);
        if ($activeBranchId !== 'all') {
            $sales30dQuery->where('branch_id', $activeBranchId);
        }
        $totalSales30d = (float) $sales30dQuery->sum('total');

        $expenseVsSalesRows = $expenses
            ->groupBy(fn ($e) => $e->category ?: 'General')
            ->map(function ($group, $cat) use ($totalSales30d) {
                $amt = round((float) $group->sum('amount'), 2);
                $share = $totalSales30d > 0 ? round(($amt / $totalSales30d) * 100, 1) : ($amt > 0 ? 100.0 : 0.0);
                return [
                    'category' => $cat,
                    'expense_amount' => $amt,
                    'share_of_revenue_pct' => $share,
                    'status' => $share > 45 ? 'high' : ($share > 25 ? 'moderate' : 'healthy'),
                ];
            })
            ->sortByDesc('expense_amount')
            ->values()
            ->take(6)
            ->all();

        $overallMarginPct = $totalLinkedRevenue > 0
            ? round((($totalLinkedRevenue - $totalRawSpend) / $totalLinkedRevenue) * 100, 1)
            : 0.0;

        return [
            'days' => $days,
            'ingredientRows' => $ingredientRows,
            'expenseVsSalesRows' => $expenseVsSalesRows,
            'totalSales30d' => round($totalSales30d, 2),
            'summary' => [
                'total_raw_spend' => round($totalRawSpend, 2),
                'total_linked_revenue' => round($totalLinkedRevenue, 2),
                'overall_margin_pct' => $overallMarginPct,
                'flagged_count' => $flaggedCount,
            ],
        ];
    }
}
