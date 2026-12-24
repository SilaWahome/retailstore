<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Depletion;
use App\Models\DiningArea;
use App\Models\DiningTable;
use App\Models\DiningZone;
use App\Models\Eightysix;
use App\Models\Ingredient;
use App\Models\InventoryLog;
use App\Models\KitchenTicket;
use App\Models\KitchenTicketItem;
use App\Models\MenuItem;
use App\Models\MenuModifier;
use App\Models\MenuModifierGroup;
use App\Models\MenuRecipe;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\RestaurantOrderItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StationPrinter;
use App\Models\User;
use App\Services\EscPosService;
use App\Support\ServerAttribution;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class RestaurantController extends Controller
{
    public function tables()
    {
        $tenant = auth()->user()->tenant;

        if ($tenant) {
            foreach ([
                ['name' => 'Food', 'description' => 'Meals and kitchen dishes (prints Food KOT).'],
                ['name' => 'Drinks & Beverages', 'description' => 'Soft drinks, water, and juices (direct receipt, no KOT).'],
                ['name' => 'Alcohol & Bar', 'description' => 'Beers, wines, spirits, and bar items (no KOT).'],
                ['name' => 'Snacks & Pastry', 'description' => 'Light snacks, cakes, and pastries.'],
            ] as $defaultCat) {
                Category::firstOrCreate(
                    ['tenant_id' => $tenant->id, 'name' => $defaultCat['name']],
                    ['description' => $defaultCat['description']]
                );
            }
        }

        $areas = DiningArea::with(['tables.currentOrder.items', 'zones'])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $categories = Category::orderBy('name')->get();

        // Ensure existing active retail products are available as searchable POS menu items
        if ($tenant) {
            $existingNames = MenuItem::where('tenant_id', $tenant->id)
                ->pluck('name')
                ->map(fn ($n) => mb_strtolower(trim($n)))
                ->all();

            $categoriesByName = $categories->pluck('id', 'name');
            $retailProducts = Product::where('tenant_id', $tenant->id)
                ->where('is_active', true)
                ->get();

            foreach ($retailProducts as $prod) {
                $key = mb_strtolower(trim($prod->name));
                if (!in_array($key, $existingNames, true)) {
                    $catLower = mb_strtolower(trim($prod->category ?? ''));
                    $isFoodCat = str_contains($catLower, 'food') || str_contains($catLower, 'meal') || str_contains($catLower, 'kitchen');
                    $haystack = $catLower . ' ' . mb_strtolower($prod->name);
                    $isDrink = !$isFoodCat && (bool) preg_match('/\b(drink|drinks|beverage|beverages|soda|soft\s*drink|water|juice|beer|wine|alcohol|spirit|spirits|liquor|bar|whisky|whiskey|vodka|gin|rum|cocktail|cider)\b/i', $haystack);

                    MenuItem::create([
                        'tenant_id' => $tenant->id,
                        'category_id' => $categoriesByName[$prod->category] ?? null,
                        'name' => $prod->name,
                        'description' => $prod->sku ? 'SKU: ' . $prod->sku : null,
                        'price_ugx' => $prod->price,
                        'station' => ($isDrink || !$prod->is_edible) ? 'bar' : 'kitchen',
                        'is_available' => true,
                    ]);
                    $existingNames[] = $key;
                }
            }
        }

        $menuItems = MenuItem::with(['category', 'modifierGroups.modifiers'])
            ->where('is_available', true)
            ->orderBy('name')
            ->get();

        $this->attachProductImages($menuItems, $tenant?->id);

        $checkedInRooms = [];
        if ($tenant && $tenant->canAccess('charge_to_room')) {
            $checkedInRooms = Booking::with('room')
                ->where('status', 'checked_in')
                ->get()
                ->map(fn ($b) => [
                    'booking_id' => $b->id,
                    'room_id' => $b->room_id,
                    'room_number' => $b->room?->room_number,
                    'guest_name' => $b->guest_name,
                ]);
        }

        return Inertia::render('Restaurant/Tables', [
            'areas' => $areas,
            'categories' => $categories,
            'menuItems' => $menuItems,
            'modifierGroups' => MenuModifierGroup::with('modifiers')->orderBy('name')->get(),
            'checkedInRooms' => $checkedInRooms,
            'servers' => User::tenantServerNames($tenant?->id),
        ]);
    }

    public function storeArea(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:100',
            'width_m' => 'nullable|numeric|min:3|max:100',
            'length_m' => 'nullable|numeric|min:3|max:100',
            'is_main_area' => 'nullable|boolean',
            'counter_width_m' => 'nullable|numeric|min:0.5|max:40',
            'counter_depth_m' => 'nullable|numeric|min:0.5|max:40',
        ]);

        $widthM = (float) ($request->width_m ?? 15.0);
        $lengthM = (float) ($request->length_m ?? 12.33);
        $isMain = $request->boolean('is_main_area');

        $area = DiningArea::create([
            'tenant_id' => auth()->user()->tenant_id,
            'name' => $request->name,
            'width_m' => $widthM,
            'length_m' => $lengthM,
            'sort_order' => $isMain ? 0 : 10,
        ]);

        if ($isMain) {
            $cw = (float) ($request->counter_width_m ?? 4.0);
            $cd = (float) ($request->counter_depth_m ?? 1.2);
            DiningZone::create([
                'tenant_id' => auth()->user()->tenant_id,
                'area_id' => $area->id,
                'name' => 'Main Counter',
                'zone_type' => 'counter',
                'pos_x' => round(min($widthM / 2, max(1.5, $cw / 2 + 0.5)), 2),
                'pos_z' => round(max(1.0, $cd / 2 + 0.5), 2),
                'width_m' => $cw,
                'depth_m' => $cd,
                'color' => '#1e293b',
            ]);
        }

        return back()->with('success', 'Dining area created.');
    }

    public function updateArea(Request $request, DiningArea $area)
    {
        $data = $request->validate([
            'name' => 'nullable|string|max:100',
            'width_m' => 'required|numeric|min:3|max:100',
            'length_m' => 'required|numeric|min:3|max:100',
        ]);

        $area->update(array_filter($data, fn ($v) => $v !== null));

        return response()->json(['area' => $area->fresh(['tables', 'zones'])]);
    }

    public function storeTable(Request $request)
    {
        $request->validate([
            'area_id' => 'required|exists:dining_areas,id',
            'table_number' => 'required|string|max:20',
            'seating_capacity' => 'required|integer|min:1|max:30',
            'shape' => 'nullable|in:square,rounded,round,high_table,rect',
            'has_floral' => 'nullable|boolean',
            'width_m' => 'nullable|numeric|min:0.5|max:8',
            'depth_m' => 'nullable|numeric|min:0.5|max:8',
        ]);

        $area = DiningArea::withCount('tables')->findOrFail($request->area_id);
        $idx = $area->tables_count;
        $cols = max(1, (int) floor(($area->width_m - 2) / 2.5));
        $posX = 2.0 + ($idx % $cols) * 2.5;
        $posZ = 2.5 + floor($idx / $cols) * 2.5;
        $shape = $request->shape ?? 'square';

        DiningTable::create([
            'tenant_id' => auth()->user()->tenant_id,
            'area_id' => $request->area_id,
            'table_number' => $request->table_number,
            'seating_capacity' => $request->seating_capacity,
            'shape' => $shape,
            'has_floral' => $shape === 'high_table' ? true : $request->boolean('has_floral'),
            'pos_x' => min($posX, max(1.5, $area->width_m - 1.5)),
            'pos_z' => min($posZ, max(1.5, $area->length_m - 1.5)),
            'width_m' => $request->width_m ?? 1.2,
            'depth_m' => $request->depth_m ?? 1.2,
            'status' => 'available',
        ]);

        return back()->with('success', 'Table added.');
    }

    public function destroyTable(DiningTable $table)
    {
        $user = auth()->user();
        if ($user->role !== 'superadmin' && (int) $table->tenant_id !== (int) $user->tenant_id) {
            abort(403, 'Unauthorized table action.');
        }

        $hasActiveOrder = false;
        if ($table->current_order_id) {
            $activeOrder = RestaurantOrder::withoutGlobalScopes()->find($table->current_order_id);
            if ($activeOrder && !in_array($activeOrder->status, ['paid', 'voided'], true)) {
                $hasActiveOrder = true;
            }
        }
        if (!$hasActiveOrder && $table->status === 'occupied') {
            $hasActiveOrder = RestaurantOrder::withoutGlobalScopes()
                ->where('table_id', $table->id)
                ->whereNotIn('status', ['paid', 'voided'])
                ->exists();
        }

        if ($hasActiveOrder) {
            return response()->json([
                'message' => "Cannot delete Table {$table->table_number} while it has an active open order. Settle or close the order first.",
            ], 422);
        }

        $tableNumber = $table->table_number;
        $tableId = $table->id;
        $table->delete();

        return response()->json([
            'deleted' => true,
            'table_id' => $tableId,
            'message' => "Table {$tableNumber} deleted.",
        ]);
    }

    public function transferTableArea(Request $request, DiningTable $table)
    {
        $user = auth()->user();
        if ($user->role !== 'superadmin' && (int) $table->tenant_id !== (int) $user->tenant_id) {
            abort(403, 'Unauthorized table action.');
        }

        $data = $request->validate([
            'target_area_id' => 'required|integer|exists:dining_areas,id',
        ]);

        $targetArea = DiningArea::withCount('tables')
            ->where('tenant_id', $table->tenant_id)
            ->findOrFail($data['target_area_id']);

        if ((int) $targetArea->id === (int) $table->area_id) {
            return response()->json([
                'message' => "Table {$table->table_number} is already in {$targetArea->name}.",
            ], 422);
        }

        $idx = $targetArea->tables_count;
        $cols = max(1, (int) floor(($targetArea->width_m - 2) / 2.5));
        $posX = min(2.0 + ($idx % $cols) * 2.5, max(1.5, $targetArea->width_m - 1.5));
        $posZ = min(2.5 + floor($idx / $cols) * 2.5, max(1.5, $targetArea->length_m - 1.5));

        $table->update([
            'area_id' => $targetArea->id,
            'pos_x' => $posX,
            'pos_z' => $posZ,
        ]);

        return response()->json([
            'transferred' => true,
            'table' => $table->fresh('currentOrder'),
            'target_area_id' => $targetArea->id,
            'target_area_name' => $targetArea->name,
            'message' => "Table {$table->table_number} moved to {$targetArea->name}.",
        ]);
    }

    public function storeZone(Request $request)
    {
        $data = $request->validate([
            'area_id' => 'required|exists:dining_areas,id',
            'name' => 'required|string|max:100',
            'zone_type' => 'required|in:counter,bar,kitchen,entrance,floral,other',
            'width_m' => 'required|numeric|min:0.4|max:40',
            'depth_m' => 'required|numeric|min:0.4|max:40',
            'pos_x' => 'nullable|numeric|min:0|max:100',
            'pos_z' => 'nullable|numeric|min:0|max:100',
            'color' => 'nullable|string|max:20',
        ]);

        $zone = DiningZone::create([
            'tenant_id' => auth()->user()->tenant_id,
            'area_id' => $data['area_id'],
            'name' => $data['name'],
            'zone_type' => $data['zone_type'],
            'pos_x' => $data['pos_x'] ?? 2.0,
            'pos_z' => $data['pos_z'] ?? 1.5,
            'width_m' => $data['width_m'],
            'depth_m' => $data['depth_m'],
            'color' => $data['color'] ?? '#1e293b',
        ]);

        return response()->json(['zone' => $zone]);
    }

    public function destroyZone(DiningZone $zone)
    {
        $zone->delete();

        return response()->json(['deleted' => true]);
    }

    public function saveLayout(Request $request, DiningArea $area)
    {
        $data = $request->validate([
            'width_m' => 'nullable|numeric|min:3|max:100',
            'length_m' => 'nullable|numeric|min:3|max:100',
            'tables' => 'nullable|array',
            'tables.*.id' => 'required|exists:dining_tables,id',
            'tables.*.pos_x' => 'required|numeric|min:0|max:100',
            'tables.*.pos_z' => 'required|numeric|min:0|max:100',
            'tables.*.width_m' => 'nullable|numeric|min:0.5|max:10',
            'tables.*.depth_m' => 'nullable|numeric|min:0.5|max:10',
            'tables.*.rotation_deg' => 'nullable|integer|min:0|max:360',
            'tables.*.shape' => 'nullable|in:square,rounded,round,high_table,rect',
            'tables.*.has_floral' => 'nullable|boolean',
            'zones' => 'nullable|array',
            'zones.*.id' => 'required|exists:dining_zones,id',
            'zones.*.pos_x' => 'required|numeric|min:0|max:100',
            'zones.*.pos_z' => 'required|numeric|min:0|max:100',
            'zones.*.width_m' => 'nullable|numeric|min:0.5|max:40',
            'zones.*.depth_m' => 'nullable|numeric|min:0.5|max:40',
        ]);

        DB::transaction(function () use ($data, $area) {
            if (!empty($data['width_m']) && !empty($data['length_m'])) {
                $area->update([
                    'width_m' => $data['width_m'],
                    'length_m' => $data['length_m'],
                ]);
            }

            foreach ($data['tables'] ?? [] as $t) {
                $shape = $t['shape'] ?? 'square';
                DiningTable::where('id', $t['id'])
                    ->where('area_id', $area->id)
                    ->update([
                        'pos_x' => $t['pos_x'],
                        'pos_z' => $t['pos_z'],
                        'width_m' => $t['width_m'] ?? 1.2,
                        'depth_m' => $t['depth_m'] ?? 1.2,
                        'rotation_deg' => $t['rotation_deg'] ?? 0,
                        'shape' => $shape,
                        'has_floral' => $shape === 'high_table' ? true : (bool) ($t['has_floral'] ?? false),
                    ]);
            }

            foreach ($data['zones'] ?? [] as $z) {
                DiningZone::where('id', $z['id'])
                    ->where('area_id', $area->id)
                    ->update([
                        'pos_x' => $z['pos_x'],
                        'pos_z' => $z['pos_z'],
                        'width_m' => $z['width_m'] ?? 3.5,
                        'depth_m' => $z['depth_m'] ?? 1.2,
                    ]);
            }
        });

        return response()->json(['saved' => true, 'area' => $area->fresh(['tables.currentOrder.items', 'zones'])]);
    }

    public function updateTableStatus(Request $request, DiningTable $table)
    {
        $request->validate([
            'status' => 'required|in:available,occupied,reserved,cleaning',
        ]);

        $data = ['status' => $request->status];
        if ($request->status === 'available') {
            $data['current_order_id'] = null;
        }
        $table->update($data);

        return response()->json(['table' => $table->fresh()]);
    }

    public function fireOrder(Request $request, EscPosService $escPos)
    {
        $request->validate([
            'table_id' => 'nullable|exists:dining_tables,id',
            'order_id' => 'nullable|exists:restaurant_orders,id',
            'guest_count' => 'nullable|integer|min:1|max:50',
            'served_by_name' => 'nullable|string|max:150',
            'direct_only' => 'nullable|boolean',
            'items' => 'required|array|min:1',
            'items.*.menu_item_id' => 'required|exists:menu_items,id',
            'items.*.quantity' => 'required|integer|min:1|max:100',
            'items.*.seat_number' => 'nullable|integer|min:1|max:30',
            'items.*.modifiers' => 'nullable|array',
            'items.*.modifiers.*.id' => 'nullable|integer',
            'items.*.modifiers.*.name' => 'required_with:items.*.modifiers|string|max:100',
            'items.*.modifiers.*.extra_price' => 'nullable|numeric|min:0',
            'items.*.modifiers.*.quantity' => 'nullable|integer|min:1|max:50',
            'items.*.special_notes' => 'nullable|string|max:255',
        ]);

        $user = auth()->user();
        $tenant = $user->tenant;
        $taxRate = (float) ($tenant->tax_rate ?? 0);
        $multiStation = $tenant->canAccess('multi_station_kot');
        $useBom = $tenant->canAccess('recipe_bom');

        $result = DB::transaction(function () use ($request, $user, $tenant, $taxRate, $multiStation, $useBom, $escPos) {
            $table = $request->table_id ? DiningTable::findOrFail($request->table_id) : null;

            $servedBy = trim((string) ($request->input('served_by_name') ?? ''));
            $resolvedServerId = ServerAttribution::resolveUserId($tenant->id, $servedBy);

            $order = null;
            if ($request->order_id) {
                $order = RestaurantOrder::findOrFail($request->order_id);
            } elseif ($table && $table->current_order_id) {
                $order = RestaurantOrder::find($table->current_order_id);
            }

            if (!$order) {
                $order = RestaurantOrder::create([
                    'tenant_id' => $tenant->id,
                    'table_id' => $table?->id,
                    'server_id' => $resolvedServerId ?? $user->id,
                    'served_by_name' => $servedBy !== '' ? $servedBy : $user->name,
                    'guest_count' => $request->guest_count ?? 1,
                    'status' => 'open',
                ]);
            } elseif ($servedBy !== '') {
                $updates = [];
                if ($order->served_by_name !== $servedBy) {
                    $updates['served_by_name'] = $servedBy;
                }
                if ($resolvedServerId && (int) $order->server_id !== $resolvedServerId) {
                    $updates['server_id'] = $resolvedServerId;
                }
                if (!empty($updates)) {
                    $order->update($updates);
                }
            }

            $itemsByStation = [];

            $directOnly = $request->boolean('direct_only');

            foreach ($request->items as $line) {
                $menuItem = MenuItem::with(['category', 'recipes.ingredient'])->findOrFail($line['menu_item_id']);
                $isEightySixed = !$menuItem->is_available
                    || Eightysix::where('tenant_id', $tenant->id)->where('menu_item_id', $menuItem->id)->exists();
                if ($isEightySixed) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'items' => "{$menuItem->name} is 86'd (out of stock) and cannot be ordered.",
                    ]);
                }
                $rawModifiers = $line['modifiers'] ?? [];
                $modIds = collect($rawModifiers)->pluck('id')->filter()->values();
                $dbModifiersById = $modIds->isNotEmpty()
                    ? MenuModifier::where('tenant_id', $tenant->id)->whereIn('id', $modIds)->get()->keyBy('id')
                    : collect();

                $modifiers = [];
                foreach ($rawModifiers as $m) {
                    $qty = max(1, (int) ($m['quantity'] ?? 1));
                    $modId = !empty($m['id']) ? (int) $m['id'] : null;
                    if (array_key_exists('extra_price', $m) && $m['extra_price'] !== null && $m['extra_price'] !== '') {
                        $unitPrice = round(max(0.0, (float) $m['extra_price']), 2);
                    } elseif ($modId && $dbModifiersById->has($modId)) {
                        $unitPrice = round((float) $dbModifiersById->get($modId)->extra_price, 2);
                    } else {
                        $unitPrice = 0.0;
                    }

                    $modifiers[] = [
                        'id' => $modId,
                        'name' => trim((string) ($m['name'] ?? '')),
                        'extra_price' => $unitPrice,
                        'quantity' => $qty,
                        'total_price' => round($unitPrice * $qty, 2),
                    ];
                }

                $modifiersTotal = round(collect($modifiers)->sum('total_price'), 2);
                $catName = mb_strtolower(trim($menuItem->category?->name ?? ''));
                $isFoodCategory = str_contains($catName, 'food') || str_contains($catName, 'meal') || str_contains($catName, 'kitchen');
                $skipKitchen = $isFoodCategory ? false : ($directOnly || $menuItem->station === 'bar');

                $orderItem = RestaurantOrderItem::create([
                    'order_id' => $order->id,
                    'menu_item_id' => $menuItem->id,
                    'item_name' => $menuItem->name,
                    'unit_price' => $menuItem->price_ugx,
                    'modifiers_total' => $modifiersTotal,
                    'quantity' => $line['quantity'],
                    'seat_number' => $line['seat_number'] ?? 1,
                    'modifiers' => $modifiers,
                    'special_notes' => $line['special_notes'] ?? null,
                    'status' => $skipKitchen ? 'served' : 'fired',
                ]);

                if (!$skipKitchen) {
                    $station = $multiStation ? $menuItem->station : 'kitchen';
                    $itemsByStation[$station][] = [
                        'order_item' => $orderItem,
                        'menu_item' => $menuItem,
                        'modifiers_summary' => collect($modifiers)
                            ->map(fn ($m) => "{$m['quantity']}x {$m['name']}")
                            ->implode(', '),
                    ];
                }

                // Always append observe-only POS depletions; decrement stock_qty when BOM is active
                if ($menuItem->recipes->isNotEmpty()) {
                    foreach ($menuItem->recipes as $recipe) {
                        if ($recipe->ingredient) {
                            $yield = max(1, (int) ($recipe->yield_portions ?? 1));
                            $deduct = round(((float) $recipe->quantity_required / $yield) * (int) $line['quantity'], 3);
                            Depletion::create([
                                'tenant_id' => $tenant->id,
                                'restaurant_order_id' => $order->id,
                                'restaurant_order_item_id' => $orderItem->id,
                                'menu_item_id' => $menuItem->id,
                                'ingredient_id' => $recipe->ingredient->id,
                                'qty' => $deduct,
                                'depleted_at' => now(),
                            ]);
                            if ($useBom) {
                                $recipe->ingredient->decrement('stock_qty', $deduct);
                            }
                        }
                    }
                }
            }

            $order->load('items');
            $order->recalculateTotals($taxRate);

            if ($table) {
                $table->update([
                    'status' => 'occupied',
                    'current_order_id' => $order->id,
                ]);
            }

            $tickets = [];
            $printResults = [];
            foreach ($itemsByStation as $station => $entries) {
                $ticket = KitchenTicket::create([
                    'tenant_id' => $tenant->id,
                    'order_id' => $order->id,
                    'table_id' => $table?->id,
                    'server_id' => $order->server_id ?? $user->id,
                    'served_by_name' => $order->served_by_name ?: $user->name,
                    'station' => $station,
                    'status' => 'pending',
                ]);

                foreach ($entries as $entry) {
                    KitchenTicketItem::create([
                        'ticket_id' => $ticket->id,
                        'order_item_id' => $entry['order_item']->id,
                        'menu_item_id' => $entry['menu_item']->id,
                        'item_name' => $entry['order_item']->item_name,
                        'quantity' => $entry['order_item']->quantity,
                        'modifiers_summary' => $entry['modifiers_summary'] ?: null,
                        'special_notes' => $entry['order_item']->special_notes,
                    ]);
                }

                $printResults[] = $escPos->dispatchKitchenTicket($ticket);
                $tickets[] = $ticket->load('items');
            }

            return [
                'order' => $order->fresh(['items', 'table', 'server']),
                'tickets' => $tickets,
                'print_results' => $printResults,
            ];
        });

        return response()->json($result);
    }

    public function updateOrderItem(Request $request, RestaurantOrder $order, RestaurantOrderItem $item)
    {
        $data = $request->validate([
            'menu_item_id' => 'nullable|exists:menu_items,id',
            'quantity' => 'required|integer|min:1|max:100',
            'special_notes' => 'nullable|string|max:255',
        ]);

        $user = auth()->user();
        $tenant = $user->tenant;
        $taxRate = (float) ($tenant->tax_rate ?? 0);
        $useBom = $tenant && $tenant->canAccess('recipe_bom');

        $updatedOrder = DB::transaction(function () use ($data, $order, $item, $tenant, $taxRate, $useBom) {
            $lockedOrder = RestaurantOrder::with('table')
                ->where('id', $order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $item->order_id !== (int) $lockedOrder->id || (int) $lockedOrder->tenant_id !== (int) $tenant->id) {
                abort(404);
            }

            if (
                in_array($lockedOrder->status, ['paid', 'posted_to_room', 'cancelled'], true)
                || in_array($lockedOrder->payment_status, ['paid', 'posted_to_room'], true)
            ) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'order' => 'Settled, room-charged, or cancelled orders cannot be modified.',
                ]);
            }

            $lockedItem = RestaurantOrderItem::where('id', $item->id)->lockForUpdate()->firstOrFail();
            $targetMenuItemId = !empty($data['menu_item_id']) ? (int) $data['menu_item_id'] : (int) $lockedItem->menu_item_id;
            $newMenuItem = MenuItem::with(['recipes.ingredient'])
                ->where('tenant_id', $lockedOrder->tenant_id)
                ->findOrFail($targetMenuItemId);

            $oldQty = (int) $lockedItem->quantity;
            $newQty = (int) $data['quantity'];

            if ($useBom) {
                $oldMenuItem = $lockedItem->menu_item_id
                    ? MenuItem::with(['recipes.ingredient'])->find($lockedItem->menu_item_id)
                    : null;

                if ($oldMenuItem && $oldMenuItem->recipes->isNotEmpty()) {
                    foreach ($oldMenuItem->recipes as $recipe) {
                        if ($recipe->ingredient) {
                            $recipe->ingredient->increment('stock_qty', (float) $recipe->quantity_required * $oldQty);
                        }
                    }
                }

                if ($newMenuItem->recipes->isNotEmpty()) {
                    foreach ($newMenuItem->recipes as $recipe) {
                        if ($recipe->ingredient) {
                            $recipe->ingredient->decrement('stock_qty', (float) $recipe->quantity_required * $newQty);
                        }
                    }
                }
            }

            $lockedItem->update([
                'menu_item_id' => $newMenuItem->id,
                'item_name' => $newMenuItem->name,
                'unit_price' => $newMenuItem->price_ugx,
                'quantity' => $newQty,
                'special_notes' => $data['special_notes'] ?? $lockedItem->special_notes,
            ]);

            KitchenTicketItem::where('order_item_id', $lockedItem->id)->update([
                'menu_item_id' => $newMenuItem->id,
                'item_name' => $newMenuItem->name,
                'quantity' => $newQty,
                'special_notes' => $lockedItem->special_notes,
            ]);

            $lockedOrder->load('items');
            $lockedOrder->recalculateTotals($taxRate);

            return $lockedOrder->fresh(['items', 'table', 'server']);
        });

        return response()->json([
            'order' => $updatedOrder,
        ]);
    }

    public function removeOrderItem(RestaurantOrder $order, RestaurantOrderItem $item)
    {
        $user = auth()->user();
        $tenant = $user->tenant;
        $taxRate = (float) ($tenant->tax_rate ?? 0);
        $useBom = $tenant && $tenant->canAccess('recipe_bom');

        $result = DB::transaction(function () use ($order, $item, $tenant, $taxRate, $useBom) {
            $lockedOrder = RestaurantOrder::with('table')
                ->where('id', $order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $item->order_id !== (int) $lockedOrder->id || (int) $lockedOrder->tenant_id !== (int) $tenant->id) {
                abort(404);
            }

            if (
                in_array($lockedOrder->status, ['paid', 'posted_to_room', 'cancelled'], true)
                || in_array($lockedOrder->payment_status, ['paid', 'posted_to_room'], true)
            ) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'order' => 'Settled, room-charged, or cancelled orders cannot be modified.',
                ]);
            }

            $lockedItem = RestaurantOrderItem::where('id', $item->id)->lockForUpdate()->firstOrFail();

            if ($useBom && $lockedItem->menu_item_id) {
                $oldMenuItem = MenuItem::with(['recipes.ingredient'])->find($lockedItem->menu_item_id);
                if ($oldMenuItem && $oldMenuItem->recipes->isNotEmpty()) {
                    foreach ($oldMenuItem->recipes as $recipe) {
                        if ($recipe->ingredient) {
                            $recipe->ingredient->increment('stock_qty', (float) $recipe->quantity_required * (int) $lockedItem->quantity);
                        }
                    }
                }
            }

            $ticketIds = KitchenTicketItem::where('order_item_id', $lockedItem->id)
                ->pluck('ticket_id')
                ->unique()
                ->values();

            KitchenTicketItem::where('order_item_id', $lockedItem->id)->delete();
            $lockedItem->delete();

            foreach ($ticketIds as $ticketId) {
                $remainingCount = KitchenTicketItem::where('ticket_id', $ticketId)->count();
                if ($remainingCount === 0) {
                    KitchenTicket::where('id', $ticketId)->delete();
                }
            }

            $lockedOrder->load('items');
            if ($lockedOrder->items->isEmpty()) {
                $lockedOrder->recalculateTotals($taxRate);
                $lockedOrder->update([
                    'status' => 'cancelled',
                    'closed_at' => now(),
                ]);

                if ($lockedOrder->table && (int) $lockedOrder->table->current_order_id === (int) $lockedOrder->id) {
                    $lockedOrder->table->update([
                        'status' => 'available',
                        'current_order_id' => null,
                    ]);
                }

                return [
                    'order' => null,
                    'order_closed' => true,
                ];
            }

            $lockedOrder->recalculateTotals($taxRate);

            return [
                'order' => $lockedOrder->fresh(['items', 'table', 'server']),
                'order_closed' => false,
            ];
        });

        return response()->json($result);
    }

    public function printBill(RestaurantOrder $order)
    {
        if ($order->status === 'open') {
            $order->update(['status' => 'bill_printed']);
        }

        return response()->json([
            'order' => $order->fresh(['items', 'table', 'server']),
        ]);
    }

    public function settleOrder(Request $request, RestaurantOrder $order)
    {
        $request->validate([
            'payment_method' => 'required|in:cash,mobile_money,card,split',
            'paid_amount_ugx' => 'required|numeric|min:0',
            'payment_reference' => 'nullable|string|max:120',
            'customer_name' => 'nullable|string|max:120',
            'mobile_money_provider' => 'nullable|in:MTN,Airtel',
            'order_type' => 'nullable|in:dine_in,takeaway',
            'release_table' => 'nullable|boolean',
        ]);

        if ($request->payment_method === 'mobile_money') {
            $missing = [];
            if (empty(trim((string) $request->input('mobile_money_provider')))) {
                $missing['mobile_money_provider'] = 'Select MTN or Airtel for Mobile Money payment.';
            }
            if (empty(trim((string) $request->input('customer_name')))) {
                $missing['customer_name'] = 'Customer Name(s) is required for Mobile Money payment.';
            }
            if (empty(trim((string) $request->input('payment_reference')))) {
                $missing['payment_reference'] = 'Transaction Number is required for Mobile Money payment.';
            }
            if (!empty($missing)) {
                throw \Illuminate\Validation\ValidationException::withMessages($missing);
            }
        }

        $changeAmount = 0.0;

        DB::transaction(function () use ($request, $order, &$changeAmount) {
            $lockedOrder = RestaurantOrder::with('table')
                ->where('id', $order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->status === 'cancelled') {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'order' => 'Cancelled orders cannot be settled.',
                ]);
            }

            if (
                in_array($lockedOrder->payment_status, ['paid', 'posted_to_room'], true)
                || in_array($lockedOrder->status, ['paid', 'posted_to_room'], true)
            ) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'order' => 'This order has already been settled.',
                ]);
            }

            $newPaid = (float) $lockedOrder->paid_amount_ugx + (float) $request->paid_amount_ugx;
            $isFullyPaid = $newPaid >= (float) $lockedOrder->total_amount_ugx;
            $changeAmount = max(0, round($newPaid - (float) $lockedOrder->total_amount_ugx, 2));
            $paymentRef = trim((string) ($request->input('payment_reference') ?? '')) ?: null;
            $customerName = trim((string) ($request->input('customer_name') ?? '')) ?: null;
            $mmProvider = $request->payment_method === 'mobile_money'
                ? ($request->input('mobile_money_provider') ?: null)
                : null;
            $orderType = $request->input('order_type') ?: ($lockedOrder->order_type ?: 'dine_in');

            $lockedOrder->update([
                'paid_amount_ugx' => $newPaid,
                'change_amount_ugx' => $changeAmount,
                'payment_method' => $request->payment_method,
                'mobile_money_provider' => $mmProvider ?? $lockedOrder->mobile_money_provider,
                'payment_reference' => $paymentRef ?? $lockedOrder->payment_reference,
                'customer_name' => $customerName ?? $lockedOrder->customer_name,
                'order_type' => $orderType,
                'payment_status' => $isFullyPaid ? 'paid' : 'partial',
                'status' => $isFullyPaid ? 'paid' : $lockedOrder->status,
                'closed_at' => $isFullyPaid ? now() : null,
            ]);

            if ($isFullyPaid) {
                $this->recordOrderAsSale(
                    $lockedOrder,
                    $request->payment_method,
                    $newPaid,
                    $paymentRef ?? $lockedOrder->payment_reference,
                    $customerName ?? $lockedOrder->customer_name,
                    $orderType,
                    $mmProvider ?? $lockedOrder->mobile_money_provider
                );
            }

            if ($isFullyPaid && $lockedOrder->table && (int) $lockedOrder->table->current_order_id === (int) $lockedOrder->id) {
                $lockedOrder->table->update([
                    'status' => $request->boolean('release_table', true) ? 'available' : 'cleaning',
                    'current_order_id' => null,
                ]);
            }
        });

        return response()->json([
            'order' => $order->fresh(['items', 'table', 'server']),
            'change_amount_ugx' => $changeAmount,
        ]);
    }

    public function kds(Request $request)
    {
        $view = $request->input('view', 'active') === 'history' ? 'history' : 'active';
        $date = $request->input('date');
        $tickets = $this->queryKdsTickets($view, $date);

        return Inertia::render('Restaurant/Kds', [
            'initialTickets' => $tickets,
            'initialView' => $view,
            'initialDate' => $date,
        ]);
    }

    public function kdsTickets(Request $request)
    {
        $view = $request->input('view', 'active') === 'history' ? 'history' : 'active';
        $date = $request->input('date');
        $tickets = $this->queryKdsTickets($view, $date);

        return response()->json(['tickets' => $tickets]);
    }

    private function queryKdsTickets(string $view, ?string $date)
    {
        $query = KitchenTicket::with(['table', 'server', 'order', 'items']);

        if ($view === 'history') {
            if ($date) {
                $query->whereDate('created_at', $date);
            } else {
                $query->where('created_at', '>=', now()->subDays(7)->startOfDay());
            }

            return $query->orderByDesc('created_at')->limit(200)->get();
        }

        return $query->whereIn('status', ['pending', 'in_prep', 'ready'])
            ->orderBy('created_at')
            ->get();
    }

    public function updateTicketStatus(Request $request, KitchenTicket $ticket)
    {
        $request->validate([
            'status' => 'required|in:pending,in_prep,ready,served',
        ]);

        $ticket->update(['status' => $request->status]);

        $itemIds = $ticket->items()->pluck('order_item_id')->filter();
        if ($itemIds->isNotEmpty()) {
            $mapped = match ($request->status) {
                'in_prep' => 'in_prep',
                'ready' => 'ready',
                'served' => 'served',
                default => 'fired',
            };
            RestaurantOrderItem::whereIn('id', $itemIds)->update(['status' => $mapped]);
        }

        return response()->json(['ticket' => $ticket->fresh(['table', 'server', 'items'])]);
    }

    public function menuSetup()
    {
        $tenant = auth()->user()->tenant;

        if ($tenant) {
            foreach ([
                ['name' => 'Food', 'description' => 'Meals and kitchen dishes (prints Food KOT).'],
                ['name' => 'Drinks & Beverages', 'description' => 'Soft drinks, water, and juices (direct receipt, no KOT).'],
                ['name' => 'Alcohol & Bar', 'description' => 'Beers, wines, spirits, and bar items (no KOT).'],
                ['name' => 'Snacks & Pastry', 'description' => 'Light snacks, cakes, and pastries.'],
            ] as $defaultCat) {
                Category::firstOrCreate(
                    ['tenant_id' => $tenant->id, 'name' => $defaultCat['name']],
                    ['description' => $defaultCat['description']]
                );
            }
        }

        $menuItems = MenuItem::with(['category', 'modifierGroups.modifiers', 'recipes.ingredient'])->orderBy('name')->get();
        $this->attachProductImages($menuItems, $tenant?->id);

        return Inertia::render('Restaurant/MenuSetup', [
            'categories' => Category::orderBy('name')->get(),
            'menuItems' => $menuItems,
            'modifierGroups' => MenuModifierGroup::with('modifiers')->orderBy('name')->get(),
            'ingredients' => Ingredient::orderBy('name')->get(),
            'stationPrinters' => StationPrinter::all(),
            'canRecipeBom' => $tenant?->canAccess('recipe_bom') ?? false,
            'canMultiStation' => $tenant?->canAccess('multi_station_kot') ?? false,
        ]);
    }

    public function storeMenuItem(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'category_id' => 'nullable|exists:categories,id',
            'price_ugx' => 'required|numeric|min:0',
            'station' => 'required|in:kitchen,bar,pastry',
            'color_tag' => 'nullable|string|max:30',
            'description' => 'nullable|string',
            'modifier_group_ids' => 'nullable|array',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,svg,webp|max:2048',
        ]);

        $item = MenuItem::create([
            'tenant_id' => auth()->user()->tenant_id,
            'category_id' => $data['category_id'] ?? null,
            'name' => $data['name'],
            'price_ugx' => $data['price_ugx'],
            'station' => $data['station'],
            'color_tag' => $data['color_tag'] ?? null,
            'description' => $data['description'] ?? null,
            'is_available' => true,
        ]);

        if (!empty($data['modifier_group_ids'])) {
            $item->modifierGroups()->sync($data['modifier_group_ids']);
        }

        $imagePath = $request->hasFile('image')
            ? $request->file('image')->store('products', 'public')
            : null;

        $this->syncMenuItemToProduct($item, $imagePath);

        return back()->with('success', 'Menu item created.');
    }

    public function updateMenuItemImage(Request $request, MenuItem $menuItem)
    {
        if ($menuItem->tenant_id !== auth()->user()->tenant_id) {
            abort(403);
        }

        $request->validate([
            'image' => 'required|image|mimes:jpeg,png,jpg,svg,webp|max:2048',
        ]);

        $imagePath = $request->file('image')->store('products', 'public');
        $this->syncMenuItemToProduct($menuItem, $imagePath);

        return response()->json(['image_path' => $imagePath]);
    }

    private function attachProductImages($menuItems, ?int $tenantId): void
    {
        if (!$tenantId) {
            return;
        }

        $productImages = Product::where('tenant_id', $tenantId)
            ->whereNotNull('image_path')
            ->where('image_path', '!=', '')
            ->get()
            ->mapWithKeys(fn ($p) => [mb_strtolower(trim($p->name)) => $p->image_path]);

        foreach ($menuItems as $item) {
            $key = mb_strtolower(trim($item->name));
            $item->setAttribute('image_path', $productImages[$key] ?? null);
        }
    }

    private function syncMenuItemToProduct(MenuItem $item, ?string $imagePath = null): Product
    {
        $existing = Product::where('tenant_id', $item->tenant_id)
            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($item->name))])
            ->first();

        if ($existing) {
            if ($imagePath !== null) {
                $existing->update(['image_path' => $imagePath]);
            }
            return $existing;
        }

        return Product::create([
            'tenant_id' => $item->tenant_id,
            'name' => $item->name,
            'category' => $item->category?->name ?? 'General',
            'sold_by' => 'unit',
            'base_unit' => 'pcs',
            'sku' => 'MENU-' . strtoupper(substr(md5($item->name . $item->id), 0, 8)),
            'price' => $item->price_ugx,
            'cost' => 0,
            'quantity' => 0,
            'low_stock_threshold' => 0,
            'is_active' => true,
            'image_path' => $imagePath,
        ]);
    }

    public function recordOrderAsSale(
        RestaurantOrder $order,
        string $paymentMethod,
        float $amountPaid,
        ?string $paymentReference = null,
        ?string $customerLabel = null,
        ?string $orderType = null,
        ?string $mobileMoneyProvider = null
    ): void {
        $order->loadMissing(['items.menuItem.category', 'table', 'server']);
        $baseCurrency = Currency::where('tenant_id', $order->tenant_id)->where('is_base', true)->first();
        $total = (float) $order->total_amount_ugx;

        $servedByName = trim((string) ($order->served_by_name ?: ($order->server?->name ?? auth()->user()?->name))) ?: null;
        $servedByUserId = ServerAttribution::resolveUserId($order->tenant_id, $servedByName)
            ?? ($order->server_id ? (int) $order->server_id : null)
            ?? auth()->id();

        $customerName = $customerLabel
            ?: ($order->customer_name ?: ($order->table ? ('Table ' . $order->table->table_number) : ('Restaurant Order #' . $order->id)));

        $effectiveOrderType = in_array($orderType, ['dine_in', 'takeaway'], true)
            ? $orderType
            : (in_array($order->order_type, ['dine_in', 'takeaway'], true) ? $order->order_type : 'dine_in');

        $sale = Sale::create([
            'tenant_id' => $order->tenant_id,
            'branch_id' => session('active_branch_id') ?? auth()->user()?->branch_id,
            'user_id' => auth()->id() ?? $order->server_id,
            'served_by_user_id' => $servedByUserId,
            'served_by_name' => $servedByName,
            'customer_name' => $customerName,
            'order_type' => $effectiveOrderType,
            'subtotal' => $order->subtotal_ugx,
            'discount' => $order->discount_ugx ?? 0,
            'tax' => $order->tax_ugx,
            'total' => $total,
            'currency_code' => $baseCurrency?->code ?? 'UGX',
            'exchange_rate' => 1,
            'amount_paid' => $amountPaid,
            'change_amount' => max(0, $amountPaid - $total),
            'payment_method' => $paymentMethod,
            'mobile_money_provider' => $mobileMoneyProvider ?? $order->mobile_money_provider,
            'payment_reference' => $paymentReference,
            'payment_status' => 'paid',
        ]);

        foreach ($order->items as $orderItem) {
            $qty = max(1, (int) $orderItem->quantity);
            $unitWithAddons = round((float) $orderItem->unit_price + (float) $orderItem->modifiers_total, 2);
            $lineTotal = round($unitWithAddons * $qty, 2);

            $addonsLabel = collect($orderItem->modifiers ?? [])
                ->map(fn ($m) => max(1, (int) ($m['quantity'] ?? 1)) . 'x ' . ($m['name'] ?? ''))
                ->filter()
                ->implode(', ');
            $portionLabel = $addonsLabel !== '' ? Str::limit($addonsLabel, 47, '...') : null;

            if ($orderItem->menuItem) {
                $product = $this->syncMenuItemToProduct($orderItem->menuItem);
            } else {
                $product = Product::firstOrCreate(
                    ['tenant_id' => $order->tenant_id, 'name' => $orderItem->item_name],
                    [
                        'category' => 'Food',
                        'sold_by' => 'unit',
                        'base_unit' => 'pcs',
                        'sku' => 'MENU-' . strtoupper(substr(md5($orderItem->item_name), 0, 8)),
                        'price' => $unitWithAddons,
                        'cost' => 0,
                        'quantity' => 0,
                        'low_stock_threshold' => 0,
                        'is_active' => true,
                    ]
                );
            }

            SaleItem::create([
                'sale_id' => $sale->id,
                'product_id' => $product->id,
                'quantity' => $qty,
                'unit_label' => 'pcs',
                'portion_label' => $portionLabel,
                'price' => $unitWithAddons,
                'total' => $lineTotal,
            ]);

            if ($product->is_in_house && (float) $product->quantity > 0) {
                $deduct = min((float) $product->quantity, (float) $qty);
                $product->decrement('quantity', $deduct);
                InventoryLog::create([
                    'tenant_id' => $order->tenant_id,
                    'branch_id' => $sale->branch_id,
                    'product_id' => $product->id,
                    'change_amount' => -$deduct,
                    'type' => 'sale',
                    'description' => 'In-house product sold via POS order #' . $order->id,
                ]);
            }
        }
    }

    public function updateMenuItemStation(Request $request, MenuItem $menuItem)
    {
        if ($menuItem->tenant_id !== auth()->user()->tenant_id) {
            abort(403);
        }

        $data = $request->validate([
            'station' => 'required|in:kitchen,bar,pastry',
        ]);

        $menuItem->update(['station' => $data['station']]);

        return response()->json(['menu_item' => $menuItem->fresh()]);
    }

    public function storeModifierGroup(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'min_selections' => 'required|integer|min:0',
            'max_selections' => 'required|integer|min:1',
            'options' => 'nullable|array',
            'options.*.name' => 'required_with:options|string|max:100',
            'options.*.extra_price' => 'nullable|numeric|min:0',
        ]);

        $group = MenuModifierGroup::create([
            'tenant_id' => auth()->user()->tenant_id,
            'name' => $data['name'],
            'min_selections' => $data['min_selections'],
            'max_selections' => $data['max_selections'],
        ]);

        foreach ($data['options'] ?? [] as $opt) {
            MenuModifier::create([
                'tenant_id' => auth()->user()->tenant_id,
                'group_id' => $group->id,
                'name' => $opt['name'],
                'extra_price' => $opt['extra_price'] ?? 0,
            ]);
        }

        return back()->with('success', 'Modifier group saved.');
    }

    public function syncMenuItemModifierGroups(Request $request, MenuItem $menuItem)
    {
        $tenantId = auth()->user()->tenant_id;
        if ($menuItem->tenant_id !== $tenantId) {
            abort(403);
        }

        $data = $request->validate([
            'modifier_group_ids' => 'nullable|array',
            'modifier_group_ids.*' => [
                'integer',
                Rule::exists('menu_modifier_groups', 'id')->where('tenant_id', $tenantId),
            ],
        ]);

        $menuItem->modifierGroups()->sync($data['modifier_group_ids'] ?? []);

        return response()->json([
            'menu_item' => $menuItem->fresh(['category', 'modifierGroups.modifiers']),
        ]);
    }

    public function storeModifierOption(Request $request, MenuModifierGroup $group)
    {
        $tenantId = auth()->user()->tenant_id;
        if ($group->tenant_id !== $tenantId) {
            abort(403);
        }

        $data = $request->validate([
            'name' => 'required|string|max:100',
            'extra_price' => 'required|numeric|min:0',
        ]);

        $modifier = MenuModifier::create([
            'tenant_id' => $tenantId,
            'group_id' => $group->id,
            'name' => trim($data['name']),
            'extra_price' => round((float) $data['extra_price'], 2),
        ]);

        if ($request->expectsJson()) {
            return response()->json(['modifier' => $modifier]);
        }

        return back()->with('success', 'Add-on option saved.');
    }

    public function updateModifierOption(Request $request, MenuModifier $modifier)
    {
        if ($modifier->tenant_id !== auth()->user()->tenant_id) {
            abort(403);
        }

        $data = $request->validate([
            'name' => 'nullable|string|max:100',
            'extra_price' => 'required|numeric|min:0',
        ]);

        $modifier->update([
            'name' => !empty($data['name']) ? trim($data['name']) : $modifier->name,
            'extra_price' => round((float) $data['extra_price'], 2),
        ]);

        if ($request->expectsJson()) {
            return response()->json(['modifier' => $modifier->fresh()]);
        }

        return back()->with('success', 'Add-on option updated.');
    }

    public function destroyModifierOption(Request $request, MenuModifier $modifier)
    {
        if ($modifier->tenant_id !== auth()->user()->tenant_id) {
            abort(403);
        }

        $modifier->delete();

        if ($request->expectsJson()) {
            return response()->json(['deleted' => true]);
        }

        return back()->with('success', 'Add-on option removed.');
    }

    public function storeIngredient(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'unit' => 'required|string|max:30',
            'stock_qty' => 'required|numeric|min:0',
            'low_stock_threshold' => 'nullable|numeric|min:0',
            'cost_per_unit' => 'nullable|numeric|min:0',
            'shelf_life_hrs' => 'nullable|integer|min:1',
            'supplier_id' => 'nullable|integer',
        ]);

        Ingredient::create([
            'tenant_id' => auth()->user()->tenant_id,
            'name' => $data['name'],
            'unit' => $data['unit'],
            'stock_qty' => $data['stock_qty'],
            'low_stock_threshold' => $data['low_stock_threshold'] ?? 0,
            'cost_per_unit' => $data['cost_per_unit'] ?? 0,
            'shelf_life_hrs' => $data['shelf_life_hrs'] ?? null,
            'supplier_id' => $data['supplier_id'] ?? null,
        ]);

        return back()->with('success', 'Ingredient added.');
    }

    public function storeRecipe(Request $request)
    {
        $data = $request->validate([
            'menu_item_id' => 'required|exists:menu_items,id',
            'ingredient_id' => 'required|exists:ingredients,id',
            'quantity_required' => 'required|numeric|min:0.001',
            'yield_portions' => 'nullable|integer|min:1|max:500',
        ]);

        MenuRecipe::updateOrCreate(
            [
                'tenant_id' => auth()->user()->tenant_id,
                'menu_item_id' => $data['menu_item_id'],
                'ingredient_id' => $data['ingredient_id'],
            ],
            [
                'quantity_required' => $data['quantity_required'],
                'yield_portions' => $data['yield_portions'] ?? 1,
            ]
        );

        return back()->with('success', 'Recipe BOM ingredient linked.');
    }

    public function saveStationPrinter(Request $request)
    {
        $data = $request->validate([
            'station' => 'required|in:kitchen,bar,pastry',
            'printer_name' => 'required|string|max:100',
            'printer_ip' => 'nullable|ip',
            'printer_port' => 'nullable|integer|min:1|max:65535',
            'is_active' => 'boolean',
        ]);

        StationPrinter::updateOrCreate(
            [
                'tenant_id' => auth()->user()->tenant_id,
                'station' => $data['station'],
            ],
            [
                'printer_name' => $data['printer_name'],
                'printer_ip' => $data['printer_ip'] ?? null,
                'printer_port' => $data['printer_port'] ?? 9100,
                'is_active' => $data['is_active'] ?? true,
            ]
        );

        return back()->with('success', 'Station printer settings saved.');
    }
}

