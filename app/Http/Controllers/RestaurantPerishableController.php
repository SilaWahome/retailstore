<?php

namespace App\Http\Controllers;

use App\Models\Delivery;
use App\Models\DeliveryLine;
use App\Models\Depletion;
use App\Models\Eightysix;
use App\Models\Ingredient;
use App\Models\MenuItem;
use App\Models\MenuRecipe;
use App\Models\ParLevel;
use App\Models\PhysicalCount;
use App\Models\PhysicalCountLine;
use App\Models\Requisition;
use App\Models\RequisitionLine;
use App\Models\Supplier;
use App\Models\WasteLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RestaurantPerishableController extends Controller
{
    public function index(Request $request)
    {
        $tenantId = auth()->user()->tenant_id;

        $suppliers = Supplier::where('tenant_id', $tenantId)->orderBy('name')->get();
        $ingredients = Ingredient::where('tenant_id', $tenantId)
            ->with(['supplier', 'parLevels'])
            ->orderBy('name')
            ->get();
        $parLevels = ParLevel::where('tenant_id', $tenantId)->with('ingredient')->get();
        $deliveries = Delivery::where('tenant_id', $tenantId)
            ->with(['supplier', 'lines.ingredient'])
            ->orderByDesc('received_at')
            ->limit(25)
            ->get();
        $requisitions = Requisition::where('tenant_id', $tenantId)
            ->with('lines.ingredient')
            ->orderByDesc('issued_at')
            ->limit(25)
            ->get();
        $wasteLogs = WasteLog::where('tenant_id', $tenantId)
            ->with('ingredient')
            ->orderByDesc('logged_at')
            ->limit(30)
            ->get();
        $eightysixes = Eightysix::where('tenant_id', $tenantId)
            ->with('menuItem')
            ->orderByDesc('since')
            ->get();
        $menuItems = MenuItem::where('tenant_id', $tenantId)->orderBy('name')->get();
        $recipes = MenuRecipe::where('tenant_id', $tenantId)
            ->with(['menuItem', 'ingredient'])
            ->orderBy('menu_item_id')
            ->get();
        $physicalCounts = PhysicalCount::where('tenant_id', $tenantId)
            ->with('lines.ingredient')
            ->orderByDesc('counted_at')
            ->limit(15)
            ->get();

        $depletionSummary = Depletion::where('tenant_id', $tenantId)
            ->where('depleted_at', '>=', now()->subDays(7))
            ->selectRaw('ingredient_id, SUM(qty) as total_depleted, COUNT(*) as line_count')
            ->groupBy('ingredient_id')
            ->get()
            ->keyBy('ingredient_id');

        $payload = compact(
            'suppliers',
            'ingredients',
            'parLevels',
            'deliveries',
            'requisitions',
            'wasteLogs',
            'eightysixes',
            'menuItems',
            'recipes',
            'physicalCounts',
            'depletionSummary'
        );

        if ($request->wantsJson()) {
            return response()->json($payload);
        }

        return view('restaurant.perishable', $payload);
    }

    public function storeSupplier(Request $request)
    {
        $tenantId = auth()->user()->tenant_id;
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'lead_time_hrs' => 'required|integer|min:1|max:720',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:120',
        ]);

        Supplier::create(['tenant_id' => $tenantId, ...$data]);

        return back()->with('success', 'Supplier saved.');
    }

    public function storeParLevel(Request $request)
    {
        $tenantId = auth()->user()->tenant_id;
        $data = $request->validate([
            'ingredient_id' => ['required', Rule::exists('ingredients', 'id')->where(fn ($q) => $q->where('tenant_id', $tenantId))],
            'outlet' => 'required|in:kitchen,bar,pastry',
            'qty' => 'required|numeric|min:0.001',
            'safety_pct' => 'required|numeric|min:0|max:200',
        ]);

        ParLevel::updateOrCreate(
            [
                'tenant_id' => $tenantId,
                'ingredient_id' => $data['ingredient_id'],
                'outlet' => $data['outlet'],
            ],
            [
                'qty' => $data['qty'],
                'safety_pct' => $data['safety_pct'],
            ]
        );

        return back()->with('success', 'Par level updated.');
    }

    public function updateIngredient(Request $request, Ingredient $ingredient)
    {
        $tenantId = auth()->user()->tenant_id;
        if ((int) $ingredient->tenant_id !== (int) $tenantId) {
            abort(403);
        }

        $data = $request->validate([
            'name' => 'required|string|max:150',
            'unit' => 'required|string|max:30',
            'stock_qty' => 'required|numeric|min:-999999|max:999999',
            'cost_per_unit' => 'nullable|numeric|min:0',
            'shelf_life_hrs' => 'nullable|integer|min:1|max:8760',
            'supplier_id' => ['nullable', Rule::exists('suppliers', 'id')->where(fn ($q) => $q->where('tenant_id', $tenantId))],
            'par_outlet' => 'nullable|in:kitchen,bar,pastry',
            'par_qty' => 'nullable|numeric|min:0.001',
            'par_safety_pct' => 'nullable|numeric|min:0|max:200',
        ]);

        $ingredient->update([
            'name' => trim($data['name']),
            'unit' => trim($data['unit']),
            'stock_qty' => round((float) $data['stock_qty'], 3),
            'cost_per_unit' => isset($data['cost_per_unit']) ? round((float) $data['cost_per_unit'], 2) : $ingredient->cost_per_unit,
            'shelf_life_hrs' => $request->filled('shelf_life_hrs') ? (int) $data['shelf_life_hrs'] : null,
            'supplier_id' => $request->filled('supplier_id') ? (int) $data['supplier_id'] : null,
        ]);

        if (!empty($data['par_outlet']) && !empty($data['par_qty'])) {
            ParLevel::updateOrCreate(
                [
                    'tenant_id' => $tenantId,
                    'ingredient_id' => $ingredient->id,
                    'outlet' => $data['par_outlet'],
                ],
                [
                    'qty' => round((float) $data['par_qty'], 2),
                    'safety_pct' => round((float) ($data['par_safety_pct'] ?? 10), 2),
                ]
            );
        }

        return back()->with('success', "Ingredient \"{$ingredient->name}\" updated.");
    }

    public function destroyIngredient(Ingredient $ingredient)
    {
        $tenantId = auth()->user()->tenant_id;
        if ((int) $ingredient->tenant_id !== (int) $tenantId) {
            abort(403);
        }

        $name = $ingredient->name;
        DB::transaction(function () use ($ingredient, $tenantId) {
            MenuRecipe::where('tenant_id', $tenantId)->where('ingredient_id', $ingredient->id)->delete();
            ParLevel::where('tenant_id', $tenantId)->where('ingredient_id', $ingredient->id)->delete();
            $ingredient->delete();
        });

        return back()->with('success', "Ingredient \"{$name}\" deleted.");
    }

    public function updateRecipe(Request $request, MenuRecipe $recipe)
    {
        $tenantId = auth()->user()->tenant_id;
        if ((int) $recipe->tenant_id !== (int) $tenantId) {
            abort(403);
        }

        $data = $request->validate([
            'menu_item_id' => ['required', Rule::exists('menu_items', 'id')->where(fn ($q) => $q->where('tenant_id', $tenantId))],
            'ingredient_id' => ['required', Rule::exists('ingredients', 'id')->where(fn ($q) => $q->where('tenant_id', $tenantId))],
            'quantity_required' => 'required|numeric|min:0.001|max:999999',
            'yield_portions' => 'required|integer|min:1|max:10000',
        ]);

        $recipe->update([
            'menu_item_id' => (int) $data['menu_item_id'],
            'ingredient_id' => (int) $data['ingredient_id'],
            'quantity_required' => round((float) $data['quantity_required'], 3),
            'yield_portions' => (int) $data['yield_portions'],
        ]);

        return back()->with('success', 'Recipe portion yield updated.');
    }

    public function destroyRecipe(MenuRecipe $recipe)
    {
        $tenantId = auth()->user()->tenant_id;
        if ((int) $recipe->tenant_id !== (int) $tenantId) {
            abort(403);
        }

        $recipe->delete();

        return back()->with('success', 'Recipe yield deleted.');
    }

    public function storeDelivery(Request $request)
    {
        $user = auth()->user();
        $tenantId = $user->tenant_id;

        $data = $request->validate([
            'supplier_id' => ['required', Rule::exists('suppliers', 'id')->where(fn ($q) => $q->where('tenant_id', $tenantId))],
            'notes' => 'nullable|string|max:255',
            'lines' => 'required|array|min:1',
            'lines.*.ingredient_id' => ['required', Rule::exists('ingredients', 'id')->where(fn ($q) => $q->where('tenant_id', $tenantId))],
            'lines.*.qty' => 'required|numeric|min:0.001',
            'lines.*.temp_c' => 'nullable|numeric|min:-50|max:120',
            'lines.*.use_by' => 'nullable|date',
            'lines.*.accepted' => 'nullable|boolean',
        ]);

        DB::transaction(function () use ($tenantId, $user, $data) {
            $receivedAt = now();
            $delivery = Delivery::create([
                'tenant_id' => $tenantId,
                'supplier_id' => $data['supplier_id'],
                'received_at' => $receivedAt,
                'received_by' => $user->name,
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($data['lines'] as $line) {
                $ingredient = Ingredient::where('tenant_id', $tenantId)->findOrFail($line['ingredient_id']);
                $accepted = array_key_exists('accepted', $line) ? (bool) $line['accepted'] : true;
                $useBy = $line['use_by'] ?? ($ingredient->shelf_life_hrs
                    ? $receivedAt->copy()->addHours((int) $ingredient->shelf_life_hrs)->toDateString()
                    : null);

                DeliveryLine::create([
                    'tenant_id' => $tenantId,
                    'delivery_id' => $delivery->id,
                    'ingredient_id' => $ingredient->id,
                    'qty' => $line['qty'],
                    'temp_c' => $line['temp_c'] ?? null,
                    'use_by' => $useBy,
                    'accepted' => $accepted,
                ]);

                if ($accepted) {
                    $ingredient->increment('stock_qty', (float) $line['qty']);
                }
            }
        });

        return back()->with('success', 'Delivery recorded and use-by dates stamped.');
    }

    public function storeRequisition(Request $request)
    {
        $user = auth()->user();
        $tenantId = $user->tenant_id;

        $data = $request->validate([
            'outlet' => 'required|in:kitchen,bar,pastry',
            'notes' => 'nullable|string|max:255',
            'lines' => 'required|array|min:1',
            'lines.*.ingredient_id' => ['required', Rule::exists('ingredients', 'id')->where(fn ($q) => $q->where('tenant_id', $tenantId))],
            'lines.*.qty' => 'required|numeric|min:0.001',
        ]);

        DB::transaction(function () use ($tenantId, $user, $data) {
            $req = Requisition::create([
                'tenant_id' => $tenantId,
                'outlet' => $data['outlet'],
                'issued_by' => $user->name,
                'issued_at' => now(),
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($data['lines'] as $line) {
                RequisitionLine::create([
                    'tenant_id' => $tenantId,
                    'requisition_id' => $req->id,
                    'ingredient_id' => $line['ingredient_id'],
                    'qty' => $line['qty'],
                ]);
            }
        });

        return back()->with('success', 'Storeroom requisition logged.');
    }

    public function storeWasteLog(Request $request)
    {
        $user = auth()->user();
        $tenantId = $user->tenant_id;

        $data = $request->validate([
            'ingredient_id' => ['required', Rule::exists('ingredients', 'id')->where(fn ($q) => $q->where('tenant_id', $tenantId))],
            'qty' => 'required|numeric|min:0.001',
            'reason' => 'required|in:spoilage,trim,overproduction,return',
            'notes' => 'nullable|string|max:255',
        ]);

        DB::transaction(function () use ($tenantId, $user, $data) {
            WasteLog::create([
                'tenant_id' => $tenantId,
                'ingredient_id' => $data['ingredient_id'],
                'qty' => $data['qty'],
                'reason' => $data['reason'],
                'logged_by' => $user->name,
                'logged_at' => now(),
                'notes' => $data['notes'] ?? null,
            ]);

            Ingredient::where('tenant_id', $tenantId)
                ->where('id', $data['ingredient_id'])
                ->decrement('stock_qty', (float) $data['qty']);
        });

        return back()->with('success', 'Waste log recorded.');
    }

    public function storePhysicalCount(Request $request)
    {
        $user = auth()->user();
        $tenantId = $user->tenant_id;

        $data = $request->validate([
            'notes' => 'nullable|string|max:255',
            'reconcile_stock' => 'nullable|boolean',
            'lines' => 'required|array|min:1',
            'lines.*.ingredient_id' => ['required', Rule::exists('ingredients', 'id')->where(fn ($q) => $q->where('tenant_id', $tenantId))],
            'lines.*.qty' => 'required|numeric|min:0',
        ]);

        $reconcile = (bool) ($data['reconcile_stock'] ?? false);

        DB::transaction(function () use ($tenantId, $user, $data, $reconcile) {
            $count = PhysicalCount::create([
                'tenant_id' => $tenantId,
                'counted_at' => now(),
                'counted_by' => $user->name,
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($data['lines'] as $line) {
                PhysicalCountLine::create([
                    'tenant_id' => $tenantId,
                    'physical_count_id' => $count->id,
                    'ingredient_id' => $line['ingredient_id'],
                    'qty' => $line['qty'],
                ]);

                if ($reconcile) {
                    Ingredient::where('tenant_id', $tenantId)
                        ->where('id', $line['ingredient_id'])
                        ->update(['stock_qty' => $line['qty']]);
                }
            }
        });

        return back()->with('success', 'Physical count saved.');
    }

    public function toggleEightysix(Request $request, MenuItem $menuItem)
    {
        $user = auth()->user();
        $tenantId = $user->tenant_id;

        if ((int) $menuItem->tenant_id !== (int) $tenantId) {
            abort(403);
        }

        $existing = Eightysix::where('tenant_id', $tenantId)
            ->where('menu_item_id', $menuItem->id)
            ->first();

        if ($existing) {
            $existing->delete();
            $menuItem->update(['is_available' => true]);
            $msg = "{$menuItem->name} restored to menu (un-86'd).";
        } else {
            Eightysix::create([
                'tenant_id' => $tenantId,
                'menu_item_id' => $menuItem->id,
                'since' => now(),
                'by_user' => $user->name,
                'reason' => $request->input('reason'),
            ]);
            $menuItem->update(['is_available' => false]);
            $msg = "{$menuItem->name} marked 86'd (unavailable on POS).";
        }

        return back()->with('success', $msg);
    }
}
