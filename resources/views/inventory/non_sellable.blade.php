@extends('layouts.app')

@section('title', 'Non-Sellable Inventory - Store Assets & Supplies')

@section('content')
<style>
    .ns-table-wrapper {
        overflow: auto;
        max-inline-size: 100%;
        max-block-size: min(620px, 75vh);
        container-type: inline-size;
    }

    .ns-table {
        width: 100%;
        border-collapse: separate;
        border-spacing: 0;
        --label-1: "Item";
        --label-2: "Category";
        --label-3: "Branch";
        --label-4: "Code";
        --label-5: "On Hand";
        --label-6: "Cost & Value";
        --label-7: "Condition";
        --label-8: "Actions";
    }

    .ns-table caption {
        position: absolute;
        width: 1px;
        height: 1px;
        padding: 0;
        margin: -1px;
        overflow: hidden;
        clip: rect(0, 0, 0, 0);
        white-space: nowrap;
        border: 0;
    }

    .ns-table thead {
        position: sticky;
        inset-block-start: 0;
        z-index: 2;
        background: var(--card-bg);
    }

    .ns-table tbody th {
        position: sticky;
        inset-inline-start: 0;
        z-index: 1;
        text-align: left;
        font-weight: 700;
        background: var(--card-bg);
    }

    .ns-table td,
    .ns-table th {
        white-space: nowrap;
    }

    @container (width < 700px) {
        .ns-table,
        .ns-table thead,
        .ns-table tbody,
        .ns-table tr,
        .ns-table th,
        .ns-table td {
            display: block;
            white-space: normal;
        }

        .ns-table thead {
            display: none;
        }

        .ns-table tr {
            margin-block-end: 1rem;
            border: 1px solid var(--card-border);
            border-radius: 12px;
            overflow: hidden;
            background: rgba(255, 255, 255, 0.02);
        }

        .ns-table tbody th {
            position: sticky;
            inset-block-start: 0;
            z-index: 2;
            padding: 0.85rem 1rem;
            border-bottom: 1px solid var(--card-border);
            background: var(--card-bg);
        }

        .ns-table td {
            padding: 0.65rem 1rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 0.75rem;
            border-bottom: 1px solid rgba(148, 163, 184, 0.08);
        }

        .ns-table td::before {
            font-size: 0.78rem;
            font-weight: 700;
            color: var(--text-muted);
            flex-shrink: 0;
        }

        .ns-table td:nth-child(2)::before { content: var(--label-2) ": "; }
        .ns-table td:nth-child(3)::before { content: var(--label-3) ": "; }
        .ns-table td:nth-child(4)::before { content: var(--label-4) ": "; }
        .ns-table td:nth-child(5)::before { content: var(--label-5) ": "; }
        .ns-table td:nth-child(6)::before { content: var(--label-6) ": "; }
        .ns-table td:nth-child(7)::before { content: var(--label-7) ": "; }
        .ns-table td:nth-child(8)::before { content: var(--label-8) ": "; }
    }

    dialog.ns-form-dialog {
        max-width: 580px;
    }
</style>

<div class="page-header">
    <div>
        <h1 class="page-title">Non-Sellable Inventory</h1>
        <p style="color: var(--text-muted); font-size: 0.88rem; margin-top: 0.25rem;">
            Track store assets and operational supplies (plates, cutlery, glasses, utensils, cleaning items, uniforms). Items here are strictly for internal stock &amp; breakage tracking and never appear on POS checkout or menus.
        </p>
    </div>
    <div class="page-actions" style="display: flex; gap: 0.65rem; flex-wrap: wrap;">
        <a href="{{ route('products.index') }}" class="btn-secondary" style="text-decoration: none;">
            🛍️ Sellable Products
        </a>
        <button type="button" id="btn-open-add-ns" class="btn-primary" style="width: auto; cursor: pointer;">
            ➕ Add Non-Sellable Item
        </button>
    </div>
</div>

{{-- KPI Cards --}}
<div class="grid-3" style="grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); margin-bottom: 1.75rem;">
    <div class="glass-panel panel-body" style="display: flex; align-items: center; gap: 0.9rem;">
        <span style="font-size: 2.1rem;">🍽️</span>
        <div>
            <div style="font-size: 1.45rem; font-weight: 800;">{{ $totalItems }}</div>
            <div style="color: var(--text-muted); font-size: 0.82rem;">Distinct Asset / Supply Types ({{ number_format($totalUnits) }} units)</div>
        </div>
    </div>
    <div class="glass-panel panel-body" style="display: flex; align-items: center; gap: 0.9rem;">
        <span style="font-size: 2.1rem; color: #f59e0b;">⚠️</span>
        <div>
            <div style="font-size: 1.45rem; font-weight: 800; color: #f59e0b;">{{ $lowStockCount }}</div>
            <div style="color: var(--text-muted); font-size: 0.82rem;">Low Stock Alerts</div>
        </div>
    </div>
    <div class="glass-panel panel-body" style="display: flex; align-items: center; gap: 0.9rem;">
        <span style="font-size: 2.1rem; color: #ef4444;">🛠️</span>
        <div>
            <div style="font-size: 1.45rem; font-weight: 800; color: #ef4444;">{{ $damagedCount }}</div>
            <div style="color: var(--text-muted); font-size: 0.82rem;">Damaged / Retired Lines</div>
        </div>
    </div>
    <div class="glass-panel panel-body" style="display: flex; align-items: center; gap: 0.9rem;">
        <span style="font-size: 2.1rem; color: #10b981;">💼</span>
        <div>
            <div style="font-size: 1.45rem; font-weight: 800; color: #10b981;">
                {{ $baseCurrency->symbol }}{{ number_format($totalAssetValue, 2) }}
            </div>
            <div style="color: var(--text-muted); font-size: 0.82rem;">Tracked Asset Value</div>
        </div>
    </div>
</div>

{{-- Filter Bar --}}
<div class="glass-panel panel-body" style="margin-bottom: 1.5rem;">
    <form method="GET" action="{{ route('non_sellable.index') }}" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 0.75rem; align-items: end;">
        <div class="form-group" style="margin: 0;">
            <label class="form-label" for="filter-search">Search</label>
            <input id="filter-search" class="form-input" type="text" name="search" value="{{ request('search') }}" placeholder="Plates, code, kitchen...">
        </div>
        <div class="form-group" style="margin: 0;">
            <label class="form-label" for="filter-category">Category</label>
            <select id="filter-category" class="form-input" name="category">
                <option value="">All Categories</option>
                @foreach($categories as $cat)
                    <option value="{{ $cat }}" {{ request('category') === $cat ? 'selected' : '' }}>{{ $cat }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group" style="margin: 0;">
            <label class="form-label" for="filter-branch">Branch</label>
            <select id="filter-branch" class="form-input" name="branch_id">
                <option value="">All Branches</option>
                @foreach($branches as $branch)
                    <option value="{{ $branch->id }}" {{ (string) request('branch_id') === (string) $branch->id ? 'selected' : '' }}>{{ $branch->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group" style="margin: 0;">
            <label class="form-label" for="filter-condition">Condition</label>
            <select id="filter-condition" class="form-input" name="condition_status">
                <option value="">Any Condition</option>
                @foreach(['good', 'fair', 'damaged', 'retired'] as $cond)
                    <option value="{{ $cond }}" {{ request('condition_status') === $cond ? 'selected' : '' }}>{{ ucfirst($cond) }}</option>
                @endforeach
            </select>
        </div>
        <div style="display: flex; gap: 0.6rem; align-items: center; flex-wrap: wrap;">
            <label style="display: inline-flex; align-items: center; gap: 0.35rem; font-size: 0.82rem; color: var(--text-muted); cursor: pointer;">
                <input type="checkbox" name="low_stock" value="1" {{ request()->boolean('low_stock') ? 'checked' : '' }}>
                Low stock only
            </label>
            <button type="submit" class="btn-primary" style="width: auto; padding: 0.55rem 1rem;">Filter</button>
            @if(request()->hasAny(['search', 'category', 'branch_id', 'condition_status', 'low_stock']))
                <a href="{{ route('non_sellable.index') }}" class="btn-secondary" style="text-decoration: none; padding: 0.55rem 0.9rem;">Reset</a>
            @endif
        </div>
    </form>
</div>

{{-- Inventory Register Table --}}
<div class="glass-panel" style="margin-bottom: 2rem; overflow: hidden;">
    <div class="panel-body" style="border-bottom: 1px solid var(--card-border); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.5rem;">
        <h2 id="non-sellable-table-heading" style="font-size: 1.15rem; font-weight: 700;">Store Supplies &amp; Operational Assets Register</h2>
        <span style="font-size: 0.8rem; color: var(--text-muted);">{{ $items->count() }} item(s) shown</span>
    </div>
    <div tabindex="0" role="region" aria-labelledby="non-sellable-table-heading" class="ns-table-wrapper custom-table-container">
        <table class="custom-table ns-table">
            <caption id="non-sellable-table-caption">Non-sellable store inventory items</caption>
            <thead>
                <tr>
                    <th>Item &amp; Location</th>
                    <th>Category</th>
                    <th>Branch</th>
                    <th>Code</th>
                    <th>On Hand / Min</th>
                    <th>Unit Cost &amp; Value</th>
                    <th>Condition</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($items as $item)
                    @php
                        $isLow = $item->isLowStock();
                        $condColor = match($item->condition_status) {
                            'good' => '#10b981',
                            'fair' => '#3b82f6',
                            'damaged' => '#f59e0b',
                            'retired' => '#ef4444',
                            default => '#94a3b8',
                        };
                    @endphp
                    <tr style="{{ $isLow ? 'background: rgba(245, 158, 11, 0.04);' : '' }}">
                        <th>
                            <div style="font-weight: 700; color: var(--text-main);">{{ $item->name }}</div>
                            @if($item->location_note)
                                <div style="font-size: 0.75rem; color: var(--text-muted); font-weight: 400; margin-top: 0.15rem;">
                                    📌 {{ $item->location_note }}
                                </div>
                            @endif
                        </th>
                        <td>
                            <span class="badge" style="background: rgba(255,255,255,0.04); border: 1px solid var(--card-border); color: var(--text-main);">
                                {{ $item->category }}
                            </span>
                        </td>
                        <td>
                            @if($item->branch)
                                <span style="font-size: 0.82rem; font-weight: 600; color: var(--primary);">📍 {{ $item->branch->name }}</span>
                            @else
                                <span style="font-size: 0.8rem; color: var(--text-muted); font-style: italic;">All Branches</span>
                            @endif
                        </td>
                        <td>
                            @if($item->item_code)
                                <code style="font-size: 0.8rem;">{{ $item->item_code }}</code>
                            @else
                                <span style="color: var(--text-muted); font-size: 0.8rem;">—</span>
                            @endif
                        </td>
                        <td>
                            <div style="display: flex; align-items: center; gap: 0.45rem; flex-wrap: wrap;">
                                <span class="badge {{ $isLow ? 'badge-cancelled' : 'badge-received' }}" style="font-size: 0.85rem;">
                                    {{ $item->quantity }} {{ $item->unit }}
                                </span>
                                <span style="font-size: 0.75rem; color: var(--text-muted);">min {{ $item->minimum_stock }}</span>
                            </div>
                        </td>
                        <td>
                            <div style="font-weight: 600;">{{ $baseCurrency->symbol }}{{ number_format($item->unit_cost, 2) }} / {{ $item->unit }}</div>
                            <div style="font-size: 0.75rem; color: var(--text-muted);">
                                Total: {{ $baseCurrency->symbol }}{{ number_format($item->quantity * $item->unit_cost, 2) }}
                            </div>
                        </td>
                        <td>
                            <span class="badge" style="background: rgba(148, 163, 184, 0.12); color: {{ $condColor }}; border: 1px solid {{ $condColor }}44;">
                                {{ strtoupper($item->condition_status) }}
                            </span>
                        </td>
                        <td>
                            <div style="display: flex; gap: 0.4rem; flex-wrap: wrap;">
                                <button type="button" class="btn-secondary btn-adjust-ns"
                                        data-item="{{ json_encode($item) }}"
                                        style="padding: 0.35rem 0.65rem; font-size: 0.78rem; color: #10b981; border-color: rgba(16, 185, 129, 0.35); cursor: pointer;">
                                    ± Stock / Breakage
                                </button>
                                <button type="button" class="btn-secondary btn-edit-ns"
                                        data-item="{{ json_encode($item) }}"
                                        style="padding: 0.35rem 0.65rem; font-size: 0.78rem; color: var(--primary); cursor: pointer;">
                                    Edit
                                </button>
                                <form action="{{ route('non_sellable.destroy', $item) }}" method="POST"
                                      data-confirm-title="Remove Non-Sellable Item?"
                                      data-confirm="Remove '{{ $item->name }}' and its stock movement logs?"
                                      data-confirm-ok="Remove"
                                      data-confirm-tone="danger"
                                      style="margin: 0;">
                                    @csrf
                                    <button type="submit" class="btn-secondary" style="padding: 0.35rem 0.65rem; font-size: 0.78rem; color: #ef4444; cursor: pointer;">
                                        Delete
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" style="text-align: center; padding: 2.25rem; color: var(--text-muted);">
                            No non-sellable items recorded yet. Click <strong>Add Non-Sellable Item</strong> to add plates, cutlery, kitchen tools, or store supplies.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- Recent Stock & Breakage Logs --}}
<div class="glass-panel" style="overflow: hidden;">
    <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
        <h2 style="font-size: 1.1rem; font-weight: 700;">Recent Stock Movements, Breakage &amp; Adjustments</h2>
    </div>
    <div class="custom-table-container" style="overflow-x: auto;">
        <table class="custom-table">
            <thead>
                <tr>
                    <th>When</th>
                    <th>Item</th>
                    <th>Action</th>
                    <th>Change</th>
                    <th>Balance After</th>
                    <th>Recorded By</th>
                    <th>Notes</th>
                </tr>
            </thead>
            <tbody>
                @forelse($recentLogs as $log)
                    <tr>
                        <td style="font-size: 0.82rem; color: var(--text-muted);">{{ $log->created_at?->format('Y-m-d H:i') }}</td>
                        <td style="font-weight: 600;">{{ $log->item?->name ?? 'Deleted Item' }}</td>
                        <td>
                            <span class="badge" style="background: rgba(148, 163, 184, 0.14); color: var(--text-main);">
                                {{ strtoupper($log->action) }}
                            </span>
                        </td>
                        <td style="font-weight: 700; color: {{ $log->quantity_change >= 0 ? '#10b981' : '#ef4444' }};">
                            {{ $log->quantity_change >= 0 ? '+' . $log->quantity_change : $log->quantity_change }}
                        </td>
                        <td>{{ $log->quantity_after }} {{ $log->item?->unit ?? '' }}</td>
                        <td>{{ $log->user?->name ?? 'System' }}</td>
                        <td style="font-size: 0.82rem; color: var(--text-muted);">{{ $log->notes }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" style="text-align: center; padding: 1.5rem; color: var(--text-muted);">No movements logged yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- Add Non-Sellable Item Modal --}}
<dialog id="addNonSellableDialog" class="app-ui-dialog ns-form-dialog" closedby="any" aria-labelledby="add-ns-title">
    <div class="app-dialog-header">
        <div class="app-dialog-icon dialog-icon-primary" aria-hidden="true">🍽️</div>
        <h1 id="add-ns-title" class="app-dialog-title">Add Non-Sellable Item</h1>
    </div>
    <form action="{{ route('non_sellable.store') }}" method="POST">
        @csrf
        <div class="app-dialog-body" style="display: flex; flex-direction: column; gap: 0.85rem;">
            <div class="grid-2" style="gap: 0.75rem;">
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="add-ns-name">Item Name *</label>
                    <input id="add-ns-name" class="form-input" type="text" name="name" required autofocus placeholder="e.g. White Ceramic Dinner Plate">
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="add-ns-category">Category *</label>
                    <input id="add-ns-category" class="form-input" type="text" name="category" list="ns-category-list" required value="Plates & Crockery">
                </div>
            </div>

            <div class="grid-2" style="gap: 0.75rem;">
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="add-ns-branch">Branch</label>
                    <select id="add-ns-branch" class="form-input" name="branch_id">
                        <option value="">All Branches</option>
                        @foreach($branches as $branch)
                            <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="add-ns-code">Asset / Tag Code</label>
                    <input id="add-ns-code" class="form-input" type="text" name="item_code" placeholder="Optional e.g. PLT-001">
                </div>
            </div>

            <div class="grid-3" style="gap: 0.75rem;">
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="add-ns-qty">Opening Quantity *</label>
                    <input id="add-ns-qty" class="form-input" type="number" min="0" name="quantity" required value="0">
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="add-ns-min">Min Alert Level *</label>
                    <input id="add-ns-min" class="form-input" type="number" min="0" name="minimum_stock" required value="10">
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="add-ns-unit">Unit *</label>
                    <input id="add-ns-unit" class="form-input" type="text" name="unit" list="ns-unit-list" required value="pcs">
                </div>
            </div>

            <div class="grid-2" style="gap: 0.75rem;">
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="add-ns-cost">Unit Replacement Cost ({{ $baseCurrency->symbol }})</label>
                    <input id="add-ns-cost" class="form-input" type="number" step="0.01" min="0" name="unit_cost" value="0">
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="add-ns-condition">Condition *</label>
                    <select id="add-ns-condition" class="form-input" name="condition_status">
                        <option value="good">Good</option>
                        <option value="fair">Fair</option>
                        <option value="damaged">Damaged</option>
                        <option value="retired">Retired</option>
                    </select>
                </div>
            </div>

            <div class="form-group" style="margin: 0;">
                <label class="form-label" for="add-ns-location">Storage / Area Location</label>
                <input id="add-ns-location" class="form-input" type="text" name="location_note" placeholder="e.g. Main Kitchen Rack 2 / Dining Hall">
            </div>

            <div class="form-group" style="margin: 0;">
                <label class="form-label" for="add-ns-notes">Notes</label>
                <textarea id="add-ns-notes" class="form-input" name="notes" rows="2" placeholder="Optional supplier, size, or care note"></textarea>
            </div>
        </div>
        <div class="app-dialog-actions">
            <button type="button" class="btn-secondary ns-dialog-close" data-dialog="addNonSellableDialog">Cancel</button>
            <button type="submit" class="btn-primary">Save Non-Sellable Item</button>
        </div>
    </form>
</dialog>

{{-- Edit Non-Sellable Item Modal --}}
<dialog id="editNonSellableDialog" class="app-ui-dialog ns-form-dialog" closedby="any" aria-labelledby="edit-ns-title">
    <div class="app-dialog-header">
        <div class="app-dialog-icon dialog-icon-primary" aria-hidden="true">✏️</div>
        <h1 id="edit-ns-title" class="app-dialog-title">Edit Non-Sellable Item</h1>
    </div>
    <form id="edit-ns-form" method="POST" action="#">
        @csrf
        <div class="app-dialog-body" style="display: flex; flex-direction: column; gap: 0.85rem;">
            <div class="grid-2" style="gap: 0.75rem;">
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="edit-ns-name">Item Name *</label>
                    <input id="edit-ns-name" class="form-input" type="text" name="name" required autofocus>
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="edit-ns-category">Category *</label>
                    <input id="edit-ns-category" class="form-input" type="text" name="category" list="ns-category-list" required>
                </div>
            </div>

            <div class="grid-2" style="gap: 0.75rem;">
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="edit-ns-branch">Branch</label>
                    <select id="edit-ns-branch" class="form-input" name="branch_id">
                        <option value="">All Branches</option>
                        @foreach($branches as $branch)
                            <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="edit-ns-code">Asset / Tag Code</label>
                    <input id="edit-ns-code" class="form-input" type="text" name="item_code">
                </div>
            </div>

            <div class="grid-3" style="gap: 0.75rem;">
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="edit-ns-unit">Unit *</label>
                    <input id="edit-ns-unit" class="form-input" type="text" name="unit" list="ns-unit-list" required>
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="edit-ns-min">Min Alert Level *</label>
                    <input id="edit-ns-min" class="form-input" type="number" min="0" name="minimum_stock" required>
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="edit-ns-cost">Unit Cost ({{ $baseCurrency->symbol }})</label>
                    <input id="edit-ns-cost" class="form-input" type="number" step="0.01" min="0" name="unit_cost">
                </div>
            </div>

            <div class="grid-2" style="gap: 0.75rem;">
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="edit-ns-condition">Condition *</label>
                    <select id="edit-ns-condition" class="form-input" name="condition_status">
                        <option value="good">Good</option>
                        <option value="fair">Fair</option>
                        <option value="damaged">Damaged</option>
                        <option value="retired">Retired</option>
                    </select>
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="edit-ns-location">Storage / Area Location</label>
                    <input id="edit-ns-location" class="form-input" type="text" name="location_note">
                </div>
            </div>

            <div class="form-group" style="margin: 0;">
                <label class="form-label" for="edit-ns-notes">Notes</label>
                <textarea id="edit-ns-notes" class="form-input" name="notes" rows="2"></textarea>
            </div>
        </div>
        <div class="app-dialog-actions">
            <button type="button" class="btn-secondary ns-dialog-close" data-dialog="editNonSellableDialog">Cancel</button>
            <button type="submit" class="btn-primary">Save Changes</button>
        </div>
    </form>
</dialog>

{{-- Stock / Breakage Adjustment Modal --}}
<dialog id="adjustNonSellableDialog" class="app-ui-dialog" closedby="any" aria-labelledby="adjust-ns-title">
    <div class="app-dialog-header">
        <div class="app-dialog-icon dialog-icon-warning" aria-hidden="true">📦</div>
        <h1 id="adjust-ns-title" class="app-dialog-title">Adjust Non-Sellable Stock</h1>
    </div>
    <form id="adjust-ns-form" method="POST" action="#">
        @csrf
        <div class="app-dialog-body" style="display: flex; flex-direction: column; gap: 0.85rem;">
            <p id="adjust-ns-summary" style="font-weight: 600; color: var(--text-main);"></p>
            <div class="form-group" style="margin: 0;">
                <label class="form-label" for="adjust-ns-action">Movement Type *</label>
                <select id="adjust-ns-action" class="form-input" name="action" required autofocus>
                    <option value="restock">Restock / New Purchase (+)</option>
                    <option value="return">Return to Store (+)</option>
                    <option value="breakage">Breakage / Damaged (-)</option>
                    <option value="loss">Lost / Missing (-)</option>
                    <option value="issue">Issued / Consumed (-)</option>
                    <option value="adjustment">Manual Signed Adjustment (+/-)</option>
                </select>
            </div>
            <div class="form-group" style="margin: 0;">
                <label class="form-label" for="adjust-ns-qty">Quantity *</label>
                <input id="adjust-ns-qty" class="form-input" type="number" name="quantity" required value="1">
            </div>
            <div class="form-group" style="margin: 0;">
                <label class="form-label" for="adjust-ns-notes">Reason / Note</label>
                <input id="adjust-ns-notes" class="form-input" type="text" name="notes" maxlength="255" placeholder="e.g. 3 plates chipped during evening service">
            </div>
        </div>
        <div class="app-dialog-actions">
            <button type="button" class="btn-secondary ns-dialog-close" data-dialog="adjustNonSellableDialog">Cancel</button>
            <button type="submit" class="btn-primary">Apply Movement</button>
        </div>
    </form>
</dialog>

<datalist id="ns-category-list">
    @foreach(\App\Http\Controllers\NonSellableInventoryController::PRESET_CATEGORIES as $presetCat)
        <option value="{{ $presetCat }}"></option>
    @endforeach
</datalist>

<datalist id="ns-unit-list">
    <option value="pcs"></option>
    <option value="sets"></option>
    <option value="boxes"></option>
    <option value="packs"></option>
    <option value="bottles"></option>
    <option value="rolls"></option>
    <option value="liters"></option>
    <option value="kg"></option>
</datalist>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const addDialog = document.getElementById('addNonSellableDialog');
    const editDialog = document.getElementById('editNonSellableDialog');
    const adjustDialog = document.getElementById('adjustNonSellableDialog');

    const updateUrlTemplate = @json(route('non_sellable.update', ['item' => '__ID__']));
    const adjustUrlTemplate = @json(route('non_sellable.adjust', ['item' => '__ID__']));

    document.getElementById('btn-open-add-ns')?.addEventListener('click', () => {
        addDialog?.showModal();
    });

    document.querySelectorAll('.ns-dialog-close').forEach((btn) => {
        btn.addEventListener('click', () => {
            const target = document.getElementById(btn.dataset.dialog);
            target?.close();
        });
    });

    // Progressive light-dismiss fallback when closedby="any" is unsupported
    if (!('closedBy' in HTMLDialogElement.prototype)) {
        const outside = (e, dialog) => {
            const r = dialog.getBoundingClientRect();
            return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
        };
        document.querySelectorAll('dialog.ns-form-dialog, #adjustNonSellableDialog').forEach((dialog) => {
            let pressedOutside = false;
            dialog.addEventListener('pointerdown', (e) => { pressedOutside = outside(e, dialog); });
            dialog.addEventListener('pointerup', (e) => { if (pressedOutside && outside(e, dialog)) dialog.close(); });
        });
    }

    document.querySelectorAll('.btn-edit-ns').forEach((btn) => {
        btn.addEventListener('click', () => {
            const item = JSON.parse(btn.dataset.item || '{}');
            document.getElementById('edit-ns-form').action = updateUrlTemplate.replace('__ID__', item.id);
            document.getElementById('edit-ns-name').value = item.name || '';
            document.getElementById('edit-ns-category').value = item.category || '';
            document.getElementById('edit-ns-branch').value = item.branch_id ?? '';
            document.getElementById('edit-ns-code').value = item.item_code || '';
            document.getElementById('edit-ns-unit').value = item.unit || 'pcs';
            document.getElementById('edit-ns-min').value = item.minimum_stock ?? 0;
            document.getElementById('edit-ns-cost').value = item.unit_cost ?? 0;
            document.getElementById('edit-ns-condition').value = item.condition_status || 'good';
            document.getElementById('edit-ns-location').value = item.location_note || '';
            document.getElementById('edit-ns-notes').value = item.notes || '';
            editDialog?.showModal();
        });
    });

    document.querySelectorAll('.btn-adjust-ns').forEach((btn) => {
        btn.addEventListener('click', () => {
            const item = JSON.parse(btn.dataset.item || '{}');
            document.getElementById('adjust-ns-form').action = adjustUrlTemplate.replace('__ID__', item.id);
            document.getElementById('adjust-ns-summary').textContent = `${item.name} — Current stock: ${item.quantity} ${item.unit}`;
            document.getElementById('adjust-ns-qty').value = 1;
            document.getElementById('adjust-ns-notes').value = '';
            adjustDialog?.showModal();
        });
    });
});
</script>
@endsection
