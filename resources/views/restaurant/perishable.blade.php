@extends('layouts.app')

@section('title', 'F&B Perishable Inventory & 86 Board')

@section('content')
<div class="page-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
    <div>
        <h1 class="page-title">F&amp;B Perishable Inventory &amp; 86 Board</h1>
        <p style="color: var(--text-muted); font-size: 0.9rem;">Par levels, supplier lead times, HACCP receiving, POS recipe depletions, waste logs, and 86 controls.</p>
    </div>
</div>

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
