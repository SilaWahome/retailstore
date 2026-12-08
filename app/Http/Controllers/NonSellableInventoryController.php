<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\NonSellableInventoryLog;
use App\Models\NonSellableItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class NonSellableInventoryController extends Controller
{
    public const PRESET_CATEGORIES = [
        'Plates & Crockery',
        'Cutlery',
        'Glassware & Cups',
        'Kitchen Utensils',
        'Linens & Uniforms',
        'Cleaning Supplies',
        'Packaging & Takeaway',
        'Furniture & Equipment',
        'General Supplies',
    ];

    public const CONDITIONS = ['good', 'fair', 'damaged', 'retired'];

    public const ADJUSTMENT_ACTIONS = ['restock', 'breakage', 'loss', 'issue', 'return', 'adjustment'];

    public function index(Request $request)
    {
        $tenantId = auth()->user()->tenant_id;

        $query = NonSellableItem::with('branch')->orderBy('name');

        if ($search = trim((string) $request->input('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%")
                    ->orWhere('item_code', 'like', "%{$search}%")
                    ->orWhere('location_note', 'like', "%{$search}%");
            });
        }

        if ($category = trim((string) $request->input('category', ''))) {
            $query->where('category', $category);
        }

        if ($branchId = $request->input('branch_id')) {
            $query->where('branch_id', (int) $branchId);
        }

        if ($condition = $request->input('condition_status')) {
            $query->where('condition_status', $condition);
        }

        if ($request->boolean('low_stock')) {
            $query->whereColumn('quantity', '<=', 'minimum_stock');
        }

        $items = $query->get();
        $allItems = NonSellableItem::all();

        $totalItems = $allItems->count();
        $totalUnits = (int) $allItems->sum('quantity');
        $lowStockCount = $allItems->filter->isLowStock()->count();
        $damagedCount = $allItems->whereIn('condition_status', ['damaged', 'retired'])->count();
        $totalAssetValue = (float) $allItems->sum(fn (NonSellableItem $i) => $i->quantity * $i->unit_cost);

        $branches = Branch::where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $categories = collect(self::PRESET_CATEGORIES)
            ->merge($allItems->pluck('category')->filter())
            ->unique()
            ->values();

        $recentLogs = NonSellableInventoryLog::with(['item', 'user'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        return view('inventory.non_sellable', compact(
            'items',
            'branches',
            'categories',
            'recentLogs',
            'totalItems',
            'totalUnits',
            'lowStockCount',
            'damagedCount',
            'totalAssetValue'
        ));
    }

    public function store(Request $request)
    {
        $tenantId = auth()->user()->tenant_id;

        $data = $request->validate([
            'name' => 'required|string|max:191',
            'category' => 'required|string|max:100',
            'branch_id' => 'nullable|integer|exists:branches,id',
            'item_code' => 'nullable|string|max:80',
            'unit' => 'required|string|max:40',
            'quantity' => 'required|integer|min:0|max:1000000',
            'minimum_stock' => 'required|integer|min:0|max:1000000',
            'unit_cost' => 'nullable|numeric|min:0|max:999999999',
            'condition_status' => ['required', Rule::in(self::CONDITIONS)],
            'location_note' => 'nullable|string|max:150',
            'notes' => 'nullable|string|max:1000',
        ]);

        if (!empty($data['branch_id'])) {
            Branch::where('tenant_id', $tenantId)->findOrFail($data['branch_id']);
        }

        $item = DB::transaction(function () use ($data, $tenantId) {
            $item = NonSellableItem::create([
                'tenant_id' => $tenantId,
                'branch_id' => $data['branch_id'] ?? null,
                'name' => $data['name'],
                'category' => $data['category'],
                'item_code' => $data['item_code'] ?? null,
                'unit' => $data['unit'],
                'quantity' => (int) $data['quantity'],
                'minimum_stock' => (int) $data['minimum_stock'],
                'unit_cost' => (float) ($data['unit_cost'] ?? 0),
                'condition_status' => $data['condition_status'],
                'location_note' => $data['location_note'] ?? null,
                'notes' => $data['notes'] ?? null,
                'is_active' => true,
            ]);

            if ($item->quantity > 0) {
                NonSellableInventoryLog::create([
                    'tenant_id' => $tenantId,
                    'non_sellable_item_id' => $item->id,
                    'user_id' => auth()->id(),
                    'action' => 'initial',
                    'quantity_change' => $item->quantity,
                    'quantity_after' => $item->quantity,
                    'notes' => 'Initial opening balance.',
                ]);
            }

            return $item;
        });

        return back()->with('success', "Non-sellable item \"{$item->name}\" added to store inventory.");
    }

    public function update(Request $request, NonSellableItem $item)
    {
        $tenantId = auth()->user()->tenant_id;
        if ($item->tenant_id !== $tenantId) {
            abort(403);
        }

        $data = $request->validate([
            'name' => 'required|string|max:191',
            'category' => 'required|string|max:100',
            'branch_id' => 'nullable|integer|exists:branches,id',
            'item_code' => 'nullable|string|max:80',
            'unit' => 'required|string|max:40',
            'minimum_stock' => 'required|integer|min:0|max:1000000',
            'unit_cost' => 'nullable|numeric|min:0|max:999999999',
            'condition_status' => ['required', Rule::in(self::CONDITIONS)],
            'location_note' => 'nullable|string|max:150',
            'notes' => 'nullable|string|max:1000',
        ]);

        if (!empty($data['branch_id'])) {
            Branch::where('tenant_id', $tenantId)->findOrFail($data['branch_id']);
        }

        $item->update([
            'branch_id' => $data['branch_id'] ?? null,
            'name' => $data['name'],
            'category' => $data['category'],
            'item_code' => $data['item_code'] ?? null,
            'unit' => $data['unit'],
            'minimum_stock' => (int) $data['minimum_stock'],
            'unit_cost' => (float) ($data['unit_cost'] ?? 0),
            'condition_status' => $data['condition_status'],
            'location_note' => $data['location_note'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);

        return back()->with('success', "Updated details for \"{$item->name}\".");
    }

    public function adjustStock(Request $request, NonSellableItem $item)
    {
        $tenantId = auth()->user()->tenant_id;
        if ($item->tenant_id !== $tenantId) {
            abort(403);
        }

        $data = $request->validate([
            'action' => ['required', Rule::in(self::ADJUSTMENT_ACTIONS)],
            'quantity' => 'required|integer|not_in:0|between:-1000000,1000000',
            'notes' => 'nullable|string|max:255',
        ]);

        $rawQty = (int) $data['quantity'];
        $action = $data['action'];

        $delta = match ($action) {
            'restock', 'return' => abs($rawQty),
            'breakage', 'loss', 'issue' => -abs($rawQty),
            default => $rawQty,
        };

        $newQty = $item->quantity + $delta;
        if ($newQty < 0) {
            return back()->with('error', "Cannot reduce stock below 0 (current quantity: {$item->quantity} {$item->unit}).");
        }

        DB::transaction(function () use ($item, $tenantId, $action, $delta, $newQty, $data) {
            $item->update(['quantity' => $newQty]);

            NonSellableInventoryLog::create([
                'tenant_id' => $tenantId,
                'non_sellable_item_id' => $item->id,
                'user_id' => auth()->id(),
                'action' => $action,
                'quantity_change' => $delta,
                'quantity_after' => $newQty,
                'notes' => $data['notes'] ?: ucfirst($action) . ' recorded.',
            ]);
        });

        $sign = $delta > 0 ? '+' : '';
        return back()->with('success', "Adjusted \"{$item->name}\" ({$sign}{$delta} {$item->unit}). Current balance: {$newQty} {$item->unit}.");
    }

    public function destroy(NonSellableItem $item)
    {
        if ($item->tenant_id !== auth()->user()->tenant_id) {
            abort(403);
        }

        $name = $item->name;
        DB::transaction(function () use ($item) {
            $item->logs()->delete();
            $item->delete();
        });

        return back()->with('success', "Removed \"{$name}\" from non-sellable inventory.");
    }
}
