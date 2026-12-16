<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductPortion;
use App\Models\Category;
use App\Models\InventoryLog;
use App\Models\Branch;
use App\Models\Ingredient;
use App\Models\InHouseBatch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public function index()
    {
        $tenantId = auth()->user()->tenant_id;
        $activeBranchId = session('active_branch_id', 'all');

        $query = Product::where('tenant_id', $tenantId)->with('branch', 'portions')->orderBy('name');
        if ($activeBranchId !== 'all') {
            $query->where(function($q) use ($activeBranchId) {
                $q->where('branch_id', $activeBranchId)->orWhereNull('branch_id');
            });
        }
        $products = $query->get();
        $categoriesList = Category::orderBy('name')->pluck('name');
        $branches = Branch::where('tenant_id', $tenantId)->where('is_active', true)->get();
        $ingredients = Ingredient::where('tenant_id', $tenantId)->orderBy('name')->get();
        $inHouseBatches = InHouseBatch::where('tenant_id', $tenantId)
            ->with(['product', 'ingredient', 'producer'])
            ->orderByDesc('produced_at')
            ->limit(25)
            ->get();

        return view('products.index', compact('products', 'categoriesList', 'branches', 'ingredients', 'inHouseBatches'));
    }

    public function toggleActive(Product $product)
    {
        // Security: ensure the product belongs to the current tenant
        if ($product->tenant_id !== auth()->user()->tenant_id) {
            abort(403);
        }

        $product->update(['is_active' => !$product->is_active]);

        $status = $product->is_active ? 'enabled' : 'disabled';
        return redirect()->route('products.index')
            ->with('success', "Product \"{$product->name}\" has been {$status} on the POS.");
    }

    public function store(Request $request)
    {
        $request->validate([
            'name'                => 'required|string|max:191',
            'category'            => 'nullable|string|max:100',
            'sku'                 => 'nullable|string|max:100',
            'sold_by'             => 'nullable|in:unit,weight,volume,length,pack',
            'base_unit'           => 'nullable|string|max:20',
            'price'               => 'required|numeric|min:0',
            'cost'                => 'required|numeric|min:0',
            'quantity'            => 'required|numeric|min:0',
            'low_stock_threshold' => 'required|numeric|min:0',
            'branch_id'           => 'nullable|exists:branches,id',
            'is_in_house'         => 'nullable|boolean',
            'is_edible'           => 'nullable|boolean',
            'image'               => 'nullable|image|mimes:jpeg,png,jpg,svg|max:2048',
            // Portions (optional)
            'portions'            => 'nullable|array',
            'portions.*.label'    => 'required_with:portions|string|max:50',
            'portions.*.quantity' => 'required_with:portions|numeric|min:0.001',
            'portions.*.price'    => 'required_with:portions|numeric|min:0',
        ]);

        $sku = $request->sku ?: $this->generateUniqueSku();

        if (Product::where('sku', $sku)->exists()) {
            return back()->withErrors(['sku' => 'The SKU/Barcode already exists in your inventory.'])->withInput();
        }

        $imagePath = null;
        if ($request->hasFile('image')) {
            $imagePath = $request->file('image')->store('products', 'public');
        }

        $catName = $request->category ? trim($request->category) : 'General';
        Category::firstOrCreate(['name' => $catName], ['description' => $catName . ' catalog category.']);

        $branchId = $request->filled('branch_id') ? $request->branch_id : (session('active_branch_id') !== 'all' ? session('active_branch_id') : null);

        DB::beginTransaction();
        try {
            $product = Product::create([
                'tenant_id'           => auth()->user()->tenant_id,
                'branch_id'           => $branchId,
                'name'                => $request->name,
                'category'            => $catName,
                'sold_by'             => $request->input('sold_by') ?: 'unit',
                'base_unit'           => $request->input('base_unit') ?: 'pcs',
                'sku'                 => $sku,
                'price'               => $request->price,
                'cost'                => $request->cost,
                'quantity'            => $request->quantity,
                'low_stock_threshold' => $request->low_stock_threshold,
                'image_path'          => $imagePath,
                'is_in_house'         => $request->boolean('is_in_house'),
                'is_edible'           => $request->has('is_edible') ? $request->boolean('is_edible') : true,
            ]);

            // Save preset portions
            $this->syncPortions($product, $request->input('portions', []));

            if ($product->quantity > 0) {
                InventoryLog::create([
                    'tenant_id'     => auth()->user()->tenant_id,
                    'branch_id'     => $branchId,
                    'product_id'    => $product->id,
                    'change_amount' => $product->quantity,
                    'type'          => 'adjustment',
                    'description'   => 'Initial stock addition upon product creation. (' . $product->quantity . ' ' . $product->base_unit . ')',
                ]);
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->withErrors(['error' => 'Failed to save product: ' . $e->getMessage()])->withInput();
        }

        return redirect()->route('products.index')->with('success', 'Product added successfully! Barcode SKU is: ' . $product->sku);
    }

    public function update(Request $request, Product $product)
    {
        $request->validate([
            'name'                => 'required|string|max:191',
            'category'            => 'nullable|string|max:100',
            'sku'                 => 'required|string|max:100',
            'sold_by'             => 'nullable|in:unit,weight,volume,length,pack',
            'base_unit'           => 'nullable|string|max:20',
            'price'               => 'required|numeric|min:0',
            'cost'                => 'required|numeric|min:0',
            'low_stock_threshold' => 'required|numeric|min:0',
            'branch_id'           => 'nullable|exists:branches,id',
            'is_in_house'         => 'nullable|boolean',
            'is_edible'           => 'nullable|boolean',
            'image'               => 'nullable|image|mimes:jpeg,png,jpg,svg|max:2048',
            'portions'            => 'nullable|array',
            'portions.*.label'    => 'required_with:portions|string|max:50',
            'portions.*.quantity' => 'required_with:portions|numeric|min:0.001',
            'portions.*.price'    => 'required_with:portions|numeric|min:0',
        ]);

        if (Product::where('sku', $request->sku)->where('id', '!=', $product->id)->exists()) {
            return back()->withErrors(['sku' => 'The SKU/Barcode is already used by another product.'])->withInput();
        }

        $catName = $request->category ? trim($request->category) : 'General';
        Category::firstOrCreate(['name' => $catName], ['description' => $catName . ' catalog category.']);

        $data = [
            'name'                => $request->name,
            'category'            => $catName,
            'sold_by'             => $request->input('sold_by') ?: ($product->sold_by ?: 'unit'),
            'base_unit'           => $request->input('base_unit') ?: ($product->base_unit ?: 'pcs'),
            'sku'                 => $request->sku,
            'price'               => $request->price,
            'cost'                => $request->cost,
            'low_stock_threshold' => $request->low_stock_threshold,
            'branch_id'           => $request->filled('branch_id') ? $request->branch_id : null,
            'is_in_house'         => $request->boolean('is_in_house'),
            'is_edible'           => $request->has('is_edible') ? $request->boolean('is_edible') : ($product->is_edible ?? true),
        ];

        if ($request->hasFile('image')) {
            if ($product->image_path) {
                Storage::disk('public')->delete($product->image_path);
            }
            $data['image_path'] = $request->file('image')->store('products', 'public');
        }

        DB::beginTransaction();
        try {
            $product->update($data);
            $this->syncPortions($product, $request->input('portions', []));
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->withErrors(['error' => 'Failed to update product: ' . $e->getMessage()])->withInput();
        }

        return redirect()->route('products.index')->with('success', 'Product details updated successfully.');
    }

    public function updateStock(Request $request, Product $product)
    {
        $request->validate([
            'adjustment_qty' => 'required|numeric',
            'description'    => 'nullable|string|max:191',
        ]);

        $change = (float) $request->adjustment_qty;
        if ($change == 0) {
            return back();
        }

        $newQty = (float) $product->quantity + $change;
        if ($newQty < 0) {
            return back()->withErrors(['adjustment_qty' => 'Adjustment would result in negative stock.'])->withInput();
        }

        $product->update(['quantity' => $newQty]);

        $branchId = $product->branch_id ?? (session('active_branch_id') !== 'all' ? session('active_branch_id') : null);

        InventoryLog::create([
            'tenant_id'     => auth()->user()->tenant_id,
            'branch_id'     => $branchId,
            'product_id'    => $product->id,
            'change_amount' => $change,
            'type'          => 'adjustment',
            'description'   => ($request->description ?: 'Manual stock adjustment.') . ' (' . number_format(abs($change), 3) . ' ' . $product->base_unit . ')',
        ]);

        return redirect()->route('products.index')->with('success', 'Stock updated successfully for ' . $product->name);
    }

    public function destroy(Product $product)
    {
        if ($product->image_path) {
            Storage::disk('public')->delete($product->image_path);
        }
        $product->delete();
        return redirect()->route('products.index')->with('success', 'Product deleted successfully.');
    }

    public function storeBatch(Request $request)
    {
        $tenantId = auth()->user()->tenant_id;

        $data = $request->validate([
            'product_id'    => ['required', Rule::exists('products', 'id')->where('tenant_id', $tenantId)],
            'produced_qty'  => 'required|numeric|min:0.001',
            'ingredient_id' => ['nullable', Rule::exists('ingredients', 'id')->where('tenant_id', $tenantId)],
            'raw_qty_used'  => 'nullable|numeric|min:0',
            'unit_cost'     => 'nullable|numeric|min:0',
            'notes'         => 'nullable|string|max:255',
        ]);

        $producedQty = round((float) $data['produced_qty'], 3);
        $rawQtyUsed = round((float) ($data['raw_qty_used'] ?? 0), 3);

        $productName = '';

        DB::transaction(function () use ($data, $tenantId, $producedQty, $rawQtyUsed, &$productName) {
            $product = Product::where('tenant_id', $tenantId)->lockForUpdate()->findOrFail($data['product_id']);
            $productName = $product->name;

            $product->increment('quantity', $producedQty);

            $updates = [];
            if (!$product->is_in_house) {
                $updates['is_in_house'] = true;
            }
            if (isset($data['unit_cost']) && (float) $data['unit_cost'] > 0) {
                $updates['cost'] = round((float) $data['unit_cost'], 2);
            }
            if ($updates !== []) {
                $product->update($updates);
            }

            $ingredient = null;
            if (!empty($data['ingredient_id']) && $rawQtyUsed > 0) {
                $ingredient = Ingredient::where('tenant_id', $tenantId)->lockForUpdate()->find($data['ingredient_id']);
                if ($ingredient) {
                    $newStock = max(0, round((float) $ingredient->stock_qty - $rawQtyUsed, 3));
                    $ingredient->update(['stock_qty' => $newStock]);
                }
            }

            $branchId = $product->branch_id ?? (session('active_branch_id') !== 'all' ? session('active_branch_id') : null);

            InHouseBatch::create([
                'tenant_id'     => $tenantId,
                'branch_id'     => $branchId,
                'product_id'    => $product->id,
                'ingredient_id' => $ingredient?->id,
                'raw_qty_used'  => $ingredient ? $rawQtyUsed : 0,
                'produced_qty'  => $producedQty,
                'unit_cost'     => isset($data['unit_cost']) ? round((float) $data['unit_cost'], 2) : (float) $product->cost,
                'notes'         => $data['notes'] ?? null,
                'produced_by'   => auth()->id(),
                'produced_at'   => now(),
            ]);

            $desc = 'In-house prep batch: +' . $producedQty . ' ' . $product->base_unit;
            if ($ingredient && $rawQtyUsed > 0) {
                $desc .= ' (consumed ' . $rawQtyUsed . ' ' . ($ingredient->unit ?? '') . ' of ' . $ingredient->name . ')';
            }

            InventoryLog::create([
                'tenant_id'     => $tenantId,
                'branch_id'     => $branchId,
                'product_id'    => $product->id,
                'change_amount' => $producedQty,
                'type'          => 'in_house_prep',
                'description'   => $desc,
            ]);
        });

        return redirect()->route('products.index')
            ->with('success', "In-house batch logged for \"{$productName}\" (+{$producedQty}). Ready for sale on POS.");
    }

    public function bulkInHouse(Request $request)
    {
        $tenantId = auth()->user()->tenant_id;

        $data = $request->validate([
            'product_ids'   => 'required|array|min:1',
            'product_ids.*' => ['integer', Rule::exists('products', 'id')->where('tenant_id', $tenantId)],
            'action'        => 'required|in:mark_in_house_edible,mark_in_house_non_edible,unmark_in_house',
        ]);

        $updates = match ($data['action']) {
            'mark_in_house_edible'     => ['is_in_house' => true, 'is_edible' => true],
            'mark_in_house_non_edible' => ['is_in_house' => true, 'is_edible' => false],
            'unmark_in_house'          => ['is_in_house' => false],
        };

        $count = Product::where('tenant_id', $tenantId)
            ->whereIn('id', $data['product_ids'])
            ->update($updates);

        $label = match ($data['action']) {
            'mark_in_house_edible'     => 'marked as In-House (Edible)',
            'mark_in_house_non_edible' => 'marked as In-House (Non-Edible Sellable)',
            'unmark_in_house'          => 'removed from In-House',
        };

        return redirect()->route('products.index')
            ->with('success', "{$count} product(s) {$label}.");
    }

    /**
     * Sync preset portions for a product.
     * Replaces all existing portions with the new list.
     */
    private function syncPortions(Product $product, array $portions): void
    {
        $product->portions()->delete();

        foreach ($portions as $index => $portion) {
            if (!isset($portion['label']) || !isset($portion['quantity']) || !isset($portion['price'])) {
                continue;
            }
            ProductPortion::create([
                'product_id' => $product->id,
                'label'      => $portion['label'],
                'quantity'   => $portion['quantity'],
                'price'      => $portion['price'],
                'sort_order' => $index,
            ]);
        }
    }

    private function generateUniqueSku()
    {
        do {
            $sku = 'LUX-' . rand(100000, 999999);
        } while (Product::where('sku', $sku)->exists());

        return $sku;
    }
}
