@extends('layouts.app')

@section('title', 'F&B Perishable Inventory & 86 Board')

@section('content')
<div class="page-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
    <div>
        <h1 class="page-title">F&amp;B Perishable Inventory, Recipe Yields &amp; 86 Board</h1>
        <p style="color: var(--text-muted); font-size: 0.9rem;">
            Record ingredients with shelf life, allocate recipe yields (e.g. <strong>2 kg of meat serves 6 portions</strong>), set par levels, receive deliveries, log waste, and 86 sold-out dishes.
        </p>
    </div>
</div>

{{-- ROW 1: RECIPE PORTION YIELD + ADD INGREDIENT --}}
<div class="grid-2" style="margin-bottom: 1.5rem; align-items: start;">
    <div class="glass-panel">
        <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
            <h2 style="font-size: 1.1rem; font-weight: 700;">Recipe Portion &amp; Yield Allocation</h2>
            <p style="color: var(--text-muted); font-size: 0.8rem; margin-top: 0.2rem;">Example: <strong>2 kg</strong> of meat serves <strong>6</strong> portions (auto-depletes 0.333 kg per plate sold).</p>
        </div>
        <form action="{{ route('restaurant.recipes.store') }}" method="POST" class="panel-body" style="display: flex; flex-direction: column; gap: 0.75rem;">
            @csrf
            <div class="grid-2">
                <div>
                    <label class="form-label" style="font-size: 0.78rem;">Menu Dish *</label>
                    <select class="form-input" name="menu_item_id" required>
                        <option value="">-- Select Dish --</option>
                        @foreach($menuItems as $mi)
                            <option value="{{ $mi->id }}">{{ $mi->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" style="font-size: 0.78rem;">Ingredient *</label>
                    <select class="form-input" name="ingredient_id" required>
                        <option value="">-- Select Ingredient --</option>
                        @foreach($ingredients as $ing)
                            <option value="{{ $ing->id }}">{{ $ing->name }} ({{ $ing->unit }})</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="grid-2">
                <div>
                    <label class="form-label" style="font-size: 0.78rem;">Batch Qty Used (e.g. 2) *</label>
                    <input class="form-input" type="number" step="0.001" min="0.001" name="quantity_required" required placeholder="2.000">
                </div>
                <div>
                    <label class="form-label" style="font-size: 0.78rem;">Serves / Yield Portions (e.g. 6) *</label>
                    <input class="form-input" type="number" min="1" max="500" name="yield_portions" value="1" required>
                </div>
            </div>
            <button type="submit" class="btn-primary" style="width: auto; align-self: flex-start;">Save Recipe Yield</button>
        </form>
    </div>

    <div class="glass-panel">
        <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
            <h2 style="font-size: 1.1rem; font-weight: 700;">Add Kitchen Ingredient</h2>
        </div>
        <form action="{{ route('restaurant.ingredients.store') }}" method="POST" class="panel-body" style="display: flex; flex-direction: column; gap: 0.75rem;">
            @csrf
            <div class="grid-2">
                <div>
                    <label class="form-label" style="font-size: 0.78rem;">Ingredient Name *</label>
                    <input class="form-input" type="text" name="name" required placeholder="e.g. Beef Steak">
                </div>
                <div>
                    <label class="form-label" style="font-size: 0.78rem;">Unit *</label>
                    <select class="form-input" name="unit" required>
                        <option value="kg">kg</option>
                        <option value="g">g</option>
                        <option value="ltr">ltr</option>
                        <option value="ml">ml</option>
                        <option value="pcs">pcs</option>
                    </select>
                </div>
            </div>
            <div class="grid-2" style="grid-template-columns: 1fr 1fr 1fr; gap: 0.6rem;">
                <div>
                    <label class="form-label" style="font-size: 0.78rem;">Opening Stock *</label>
                    <input class="form-input" type="number" step="0.001" min="0" name="stock_qty" value="0" required>
                </div>
                <div>
                    <label class="form-label" style="font-size: 0.78rem;">Shelf Life (hrs)</label>
                    <input class="form-input" type="number" min="1" name="shelf_life_hrs" placeholder="48">
                </div>
                <div>
                    <label class="form-label" style="font-size: 0.78rem;">Supplier</label>
                    <select class="form-input" name="supplier_id">
                        <option value="">None</option>
                        @foreach($suppliers as $sup)
                            <option value="{{ $sup->id }}">{{ $sup->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <button type="submit" class="btn-primary" style="width: auto; align-self: flex-start;">Add Ingredient</button>
        </form>
    </div>
</div>

{{-- ROW 2: PAR LEVELS + RECEIVE DELIVERY + WASTE LOG --}}
<div class="grid-3" style="margin-bottom: 1.5rem; align-items: start;">
    <div class="glass-panel">
        <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
            <h2 style="font-size: 1.05rem; font-weight: 700;">Set Outlet Par Level</h2>
        </div>
        <form action="{{ route('restaurant.perishable.par-levels.store') }}" method="POST" class="panel-body" style="display: flex; flex-direction: column; gap: 0.65rem;">
            @csrf
            <div>
                <label class="form-label" style="font-size: 0.78rem;">Ingredient *</label>
                <select class="form-input" name="ingredient_id" required>
                    @foreach($ingredients as $ing)
                        <option value="{{ $ing->id }}">{{ $ing->name }} ({{ $ing->unit }})</option>
                    @endforeach
                </select>
            </div>
            <div class="grid-2" style="grid-template-columns: 1fr 1fr 1fr; gap: 0.5rem;">
                <div>
                    <label class="form-label" style="font-size: 0.75rem;">Outlet</label>
                    <select class="form-input" name="outlet" required>
                        <option value="kitchen">Kitchen</option>
                        <option value="bar">Bar</option>
                        <option value="pastry">Pastry</option>
                    </select>
                </div>
                <div>
                    <label class="form-label" style="font-size: 0.75rem;">Par Qty *</label>
                    <input class="form-input" type="number" step="0.001" min="0.001" name="qty" required>
                </div>
                <div>
                    <label class="form-label" style="font-size: 0.75rem;">Safety %</label>
                    <input class="form-input" type="number" step="1" min="0" name="safety_pct" value="10" required>
                </div>
            </div>
            <button type="submit" class="btn-primary" style="width: auto; align-self: flex-start;">Save Par</button>
        </form>
    </div>

    <div class="glass-panel">
        <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
            <h2 style="font-size: 1.05rem; font-weight: 700;">Receive Delivery (HACCP)</h2>
        </div>
        <form action="{{ route('restaurant.perishable.deliveries.store') }}" method="POST" class="panel-body" style="display: flex; flex-direction: column; gap: 0.65rem;">
            @csrf
            <div class="grid-2">
                <div>
                    <label class="form-label" style="font-size: 0.75rem;">Supplier *</label>
                    <select class="form-input" name="supplier_id" required>
                        @foreach($suppliers as $sup)
                            <option value="{{ $sup->id }}">{{ $sup->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" style="font-size: 0.75rem;">Ingredient *</label>
                    <select class="form-input" name="lines[0][ingredient_id]" required>
                        @foreach($ingredients as $ing)
                            <option value="{{ $ing->id }}">{{ $ing->name }} ({{ $ing->unit }})</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="grid-2" style="grid-template-columns: 1fr 1fr; gap: 0.5rem;">
                <div>
                    <label class="form-label" style="font-size: 0.75rem;">Qty Received *</label>
                    <input class="form-input" type="number" step="0.001" min="0.001" name="lines[0][qty]" required>
                </div>
                <div>
                    <label class="form-label" style="font-size: 0.75rem;">Temp (°C)</label>
                    <input class="form-input" type="number" step="0.1" name="lines[0][temp_c]" placeholder="3.5">
                </div>
            </div>
            <input type="hidden" name="lines[0][accepted]" value="1">
            <button type="submit" class="btn-primary" style="width: auto; align-self: flex-start;">Record Delivery</button>
        </form>
    </div>

    <div class="glass-panel">
        <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
            <h2 style="font-size: 1.05rem; font-weight: 700;">Log Spoilage / Waste</h2>
        </div>
        <form action="{{ route('restaurant.perishable.waste.store') }}" method="POST" class="panel-body" style="display: flex; flex-direction: column; gap: 0.65rem;">
            @csrf
            <div>
                <label class="form-label" style="font-size: 0.78rem;">Ingredient *</label>
                <select class="form-input" name="ingredient_id" required>
                    @foreach($ingredients as $ing)
                        <option value="{{ $ing->id }}">{{ $ing->name }} ({{ $ing->unit }})</option>
                    @endforeach
                </select>
            </div>
            <div class="grid-2">
                <div>
                    <label class="form-label" style="font-size: 0.75rem;">Waste Qty *</label>
                    <input class="form-input" type="number" step="0.001" min="0.001" name="qty" required>
                </div>
                <div>
                    <label class="form-label" style="font-size: 0.75rem;">Reason *</label>
                    <select class="form-input" name="reason" required>
                        <option value="spoilage">Spoilage</option>
                        <option value="trim">Trim / Prep Loss</option>
                        <option value="overproduction">Overproduction</option>
                        <option value="return">Guest Return</option>
                    </select>
                </div>
            </div>
            <button type="submit" class="btn-primary" style="width: auto; align-self: flex-start;">Log Waste</button>
        </form>
    </div>
</div>

{{-- ROW 3: 86 BOARD + SUPPLIER --}}
<div class="grid-2" style="margin-bottom: 1.5rem; align-items: start;">
    <div class="glass-panel">
        <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
            <h2 style="font-size: 1.1rem; font-weight: 700;">86 Board (Front-of-House Sold Out)</h2>
        </div>
        <div class="panel-body">
            <div style="display: flex; flex-wrap: wrap; gap: 0.5rem;">
                @foreach($menuItems as $mi)
                    @php $is86 = $eightysixes->contains('menu_item_id', $mi->id) || !$mi->is_available; @endphp
                    <form action="{{ route('restaurant.perishable.eightysix.toggle', $mi) }}" method="POST">
                        @csrf
                        <button type="submit" class="btn-secondary" style="cursor: pointer; font-size: 0.8rem; border-color: {{ $is86 ? '#ef4444' : 'var(--card-border)' }}; color: {{ $is86 ? '#fca5a5' : 'var(--text-main)' }};">
                            {{ $is86 ? '86\'D: ' : '' }}{{ $mi->name }}
                        </button>
                    </form>
                @endforeach
            </div>
        </div>
    </div>

    <div class="glass-panel">
        <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
            <h2 style="font-size: 1.1rem; font-weight: 700;">Add Supplier</h2>
        </div>
        <form action="{{ route('restaurant.perishable.suppliers.store') }}" method="POST" class="panel-body" style="display: grid; grid-template-columns: 2fr 1fr auto; gap: 0.6rem; align-items: end;">
            @csrf
            <div>
                <label class="form-label" style="font-size: 0.78rem;">Supplier Name *</label>
                <input class="form-input" type="text" name="name" required>
            </div>
            <div>
                <label class="form-label" style="font-size: 0.78rem;">Lead Time (hrs) *</label>
                <input class="form-input" type="number" name="lead_time_hrs" min="1" value="24" required>
            </div>
            <button type="submit" class="btn-primary">Save</button>
        </form>
    </div>
</div>

{{-- RECIPE YIELDS TABLE --}}
<div class="glass-panel" style="margin-bottom: 1.5rem; overflow: hidden;">
    <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
        <h2 style="font-size: 1.1rem; font-weight: 700;">Configured Recipe Portion Yields</h2>
    </div>
    <div class="custom-table-container" style="overflow-x: auto;">
        <table class="custom-table">
            <thead>
                <tr>
                    <th>Menu Dish</th>
                    <th>Ingredient</th>
                    <th>Batch Qty</th>
                    <th>Serves (Yield)</th>
                    <th>Depletion Per Portion</th>
                </tr>
            </thead>
            <tbody>
                @forelse($recipes as $rec)
                    @php
                        $yield = max(1, (int) ($rec->yield_portions ?? 1));
                        $perPortion = (float) $rec->quantity_required / $yield;
                    @endphp
                    <tr>
                        <td style="font-weight: 700;">{{ $rec->menuItem?->name ?? 'Dish #' . $rec->menu_item_id }}</td>
                        <td>{{ $rec->ingredient?->name ?? 'Ingredient #' . $rec->ingredient_id }}</td>
                        <td>{{ number_format((float) $rec->quantity_required, 3) }} {{ $rec->ingredient?->unit }}</td>
                        <td>{{ $yield }} portion(s)</td>
                        <td style="color: var(--accent-emerald); font-weight: 600;">{{ number_format($perPortion, 3) }} {{ $rec->ingredient?->unit }} / serving</td>
                    </tr>
                @empty
                    <tr><td colspan="5" style="text-align: center; padding: 1.25rem; color: var(--text-muted);">No recipe yields linked yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- INGREDIENTS & DEPLETIONS TABLE --}}
<div class="glass-panel" style="margin-bottom: 1.5rem; overflow: hidden;">
    <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
        <h2 style="font-size: 1.1rem; font-weight: 700;">Ingredients, Par Levels &amp; 7-Day POS Depletions</h2>
    </div>
    <div class="custom-table-container" style="overflow-x: auto;">
        <table class="custom-table">
            <thead>
                <tr>
                    <th>Ingredient</th>
                    <th>Unit</th>
                    <th>On Hand</th>
                    <th>Shelf Life</th>
                    <th>7d POS Depleted</th>
                    <th>Par Levels</th>
                </tr>
            </thead>
            <tbody>
                @forelse($ingredients as $ing)
                    @php $dep = $depletionSummary->get($ing->id); @endphp
                    <tr>
                        <td style="font-weight: 700;">{{ $ing->name }}</td>
                        <td>{{ $ing->unit }}</td>
                        <td>{{ number_format((float) $ing->stock_qty, 2) }}</td>
                        <td>{{ $ing->shelf_life_hrs ? $ing->shelf_life_hrs . ' hrs' : 'Non-perishable' }}</td>
                        <td>{{ number_format((float) ($dep->total_depleted ?? 0), 2) }} ({{ (int) ($dep->line_count ?? 0) }} rings)</td>
                        <td>
                            @forelse($ing->parLevels as $par)
                                <span class="badge">{{ strtoupper($par->outlet) }}: {{ number_format((float) $par->qty, 1) }} (+{{ number_format((float) $par->safety_pct, 0) }}%)</span>
                            @empty
                                <span style="color: var(--text-muted); font-size: 0.8rem;">-</span>
                            @endforelse
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" style="text-align: center; padding: 1.5rem; color: var(--text-muted);">No ingredients configured.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
