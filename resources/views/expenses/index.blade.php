@extends('layouts.app')

@section('title', 'Daily Expenses - Retail Store POS')

@section('content')
<div class="page-header">
    <h1 class="page-title">Daily Expense Tracking</h1>
    <div class="page-actions">
        <a href="#log-expense-form" class="btn-primary" style="text-decoration: none; display: inline-flex; align-items: center; gap: 0.5rem;">
            <span>💸</span> Log Daily Expenses
        </a>
    </div>
</div>

<div class="grid-2" style="margin-bottom: 2rem;">
    <div class="glass-panel panel-body" style="display: flex; align-items: center; gap: 1rem; border-left: 5px solid var(--accent-coral);">
        <span style="font-size: 2.5rem; color: var(--accent-coral);">📉</span>
        <div>
            <h3 style="font-size: 1.5rem; font-weight: 700; color: var(--text-main);">
                {{ number_format($todayTotal, 2) }}
            </h3>
            <p style="color: var(--text-muted); font-size: 0.9rem;">Today's Total Expenses</p>
        </div>
    </div>
    <div class="glass-panel panel-body" style="display: flex; align-items: center; gap: 1rem; border-left: 5px solid var(--accent-amber);">
        <span style="font-size: 2.5rem; color: var(--accent-amber);">📅</span>
        <div>
            <h3 style="font-size: 1.5rem; font-weight: 700; color: var(--text-main);">
                {{ number_format($monthTotal, 2) }}
            </h3>
            <p style="color: var(--text-muted); font-size: 0.9rem;">This Month's Total Expenses</p>
        </div>
    </div>
</div>

<div class="glass-panel" id="log-expense-form" style="margin-bottom: 2rem;">
    <div class="panel-body" style="border-bottom: 1px solid var(--card-border); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem;">
        <div>
            <h2 style="font-size: 1.25rem; font-weight: 700;">Log Daily Expenses (Single or Multiple)</h2>
            <p style="color: var(--text-muted); font-size: 0.85rem; margin-top: 0.25rem;">Add multiple items for the day (e.g., electricity, tomatoes, transport) and log the daily total at once.</p>
        </div>
        <button type="button" id="add-expense-row" class="btn-secondary" style="font-weight: 700; cursor: pointer;">
            + Add Another Expense
        </button>
    </div>
    <form action="{{ route('expenses.store') }}" method="POST" class="panel-body" style="display: flex; flex-direction: column; gap: 1.25rem;">
        @csrf

        <div class="grid-2">
            <div class="form-group">
                <label class="form-label" for="expense_date">Expense Date *</label>
                <input class="form-input" type="date" id="expense_date" name="expense_date" required value="{{ old('expense_date', date('Y-m-d')) }}">
            </div>
            <div class="form-group">
                <label class="form-label" for="branch_id">Target Branch</label>
                <select class="form-input" id="branch_id" name="branch_id" style="padding: 0.75rem; font-size: 0.95rem;">
                    <option value="">🏢 Default / Active Branch Context</option>
                    @foreach($branches as $branch)
                        <option value="{{ $branch->id }}">📍 {{ $branch->name }} ({{ $branch->code ?? 'MAIN' }})</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div id="expense-rows" style="display: flex; flex-direction: column; gap: 0.75rem;">
            <div class="expense-row" style="display: grid; grid-template-columns: 1.2fr 1.6fr 0.9fr auto; gap: 0.75rem; align-items: end; padding: 0.85rem; border: 1px solid var(--card-border); border-radius: 10px; background: rgba(148, 163, 184, 0.05);">
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" style="font-size: 0.78rem;">Category *</label>
                    <select class="form-input" name="items[0][category]" required style="padding: 0.65rem; font-size: 0.9rem;">
                        <option value="utilities">Utilities (Electricity, Water, Internet)</option>
                        <option value="ingredients">Kitchen / Ingredients (Tomatoes, Meat, etc.)</option>
                        <option value="supplies">Store Supplies & Cleaning</option>
                        <option value="transport">Transport & Delivery</option>
                        <option value="rent">Rent / Property Lease</option>
                        <option value="salaries">Salaries & Wages</option>
                        <option value="marketing">Marketing & Ads</option>
                        <option value="other">Other Miscellaneous</option>
                    </select>
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" style="font-size: 0.78rem;">Item / Description</label>
                    <input class="form-input" type="text" name="items[0][description]" placeholder="e.g. Electricity bill or Tomatoes">
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" style="font-size: 0.78rem;">Amount *</label>
                    <input class="form-input expense-amount-input" type="number" step="0.01" min="0.01" name="items[0][amount]" required placeholder="0.00">
                </div>
                <button type="button" class="btn-secondary remove-expense-row" title="Remove row" style="padding: 0.65rem 0.8rem; color: #ef4444; border-color: rgba(239, 68, 68, 0.3); cursor: pointer; display: none;">
                    ✕
                </button>
            </div>
        </div>

        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem; padding-top: 0.5rem; border-top: 1px solid var(--card-border);">
            <div style="font-size: 1rem; font-weight: 700; color: var(--text-main);">
                Total for This Batch: <span id="batch-expense-total" style="color: var(--accent-coral, #ef4444); font-size: 1.25rem;">0.00</span>
            </div>
            <button type="submit" class="btn-primary" style="width: auto; padding: 0.85rem 2rem;">Log All Expenses</button>
        </div>
    </form>
</div>

@if(isset($dailyTotals) && $dailyTotals->count())
<div class="glass-panel" style="margin-bottom: 2rem; overflow: hidden;">
    <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
        <h2 style="font-size: 1.15rem; font-weight: 700;">Total Expense Per Day</h2>
    </div>
    <div class="custom-table-container" style="overflow-x: auto;">
        <table class="custom-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Items Logged</th>
                    <th>Daily Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach($dailyTotals as $day)
                    <tr>
                        <td style="font-weight: 600;">{{ \Carbon\Carbon::parse($day->expense_date)->format('Y-m-d') }}</td>
                        <td>{{ $day->items_count }} {{ \Illuminate\Support\Str::plural('item', $day->items_count) }}</td>
                        <td style="font-weight: 700; color: #ef4444;">{{ number_format($day->total_amount, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

<div class="glass-panel" style="margin-bottom: 2rem; overflow: hidden;">
    <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
        <h2 style="font-size: 1.25rem; font-weight: 700;">Expense History</h2>
    </div>
    <div class="custom-table-container" style="overflow-x: auto;">
        <table class="custom-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Branch</th>
                    <th>Category</th>
                    <th>Description</th>
                    <th>Logged By</th>
                    <th>Amount</th>
                    @if(in_array(auth()->user()->role, ['admin', 'manager', 'accountant']))
                        <th>Actions</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @forelse($expenses as $expense)
                    <tr>
                        <td>{{ $expense->expense_date->format('Y-m-d') }}</td>
                        <td>
                            @if($expense->branch)
                                <span style="font-size: 0.8rem; font-weight: 600; background: rgba(139, 92, 246, 0.1); color: var(--primary); padding: 0.2rem 0.5rem; border-radius: 4px;">
                                    📍 {{ $expense->branch->name }}
                                </span>
                            @else
                                <span style="font-size: 0.8rem; color: var(--text-muted); font-style: italic;">All Branches</span>
                            @endif
                        </td>
                        <td>
                            <span class="badge" style="background: rgba(139, 92, 246, 0.12); color: var(--text-main); border: 1px solid var(--card-border);">
                                {{ strtoupper($expense->category) }}
                            </span>
                        </td>
                        <td>{{ $expense->description ?: 'N/A' }}</td>
                        <td>{{ $expense->user->name ?? 'System' }}</td>
                        <td style="font-weight: 600; color: #ef4444;">
                            {{ number_format($expense->amount, 2) }}
                        </td>
                        @if(in_array(auth()->user()->role, ['admin', 'manager', 'accountant']))
                            <td>
                                <form action="{{ route('expenses.destroy', $expense) }}" method="POST"
                                      data-confirm-title="Delete Expense?"
                                      data-confirm="Delete this expense ({{ number_format($expense->amount, 2) }})?"
                                      data-confirm-ok="Okay, Delete"
                                      data-confirm-tone="danger"
                                      style="margin: 0;">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn-secondary" style="color: #ef4444; border-color: rgba(239, 68, 68, 0.3); padding: 0.3rem 0.6rem; font-size: 0.78rem; cursor: pointer;">
                                        Delete
                                    </button>
                                </form>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ in_array(auth()->user()->role, ['admin', 'manager', 'accountant']) ? 7 : 6 }}" style="text-align: center; color: var(--text-muted); padding: 2rem;">
                            No expenses logged yet. Add your first expense above!
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const rowsContainer = document.getElementById('expense-rows');
    const addBtn = document.getElementById('add-expense-row');
    const totalEl = document.getElementById('batch-expense-total');
    if (!rowsContainer || !addBtn || !totalEl) return;

    const updateIndicesAndTotal = () => {
        const rows = rowsContainer.querySelectorAll('.expense-row');
        let sum = 0;

        rows.forEach((row, index) => {
            row.querySelector('select').name = `items[${index}][category]`;
            row.querySelector('input[type="text"]').name = `items[${index}][description]`;
            const amountInput = row.querySelector('.expense-amount-input');
            amountInput.name = `items[${index}][amount]`;
            const val = parseFloat(amountInput.value);
            if (!isNaN(val) && val > 0) sum += val;

            const removeBtn = row.querySelector('.remove-expense-row');
            removeBtn.style.display = rows.length > 1 ? 'inline-flex' : 'none';
        });

        totalEl.textContent = sum.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    };

    addBtn.addEventListener('click', () => {
        const firstRow = rowsContainer.querySelector('.expense-row');
        const clone = firstRow.cloneNode(true);
        clone.querySelector('input[type="text"]').value = '';
        clone.querySelector('.expense-amount-input').value = '';
        rowsContainer.appendChild(clone);
        updateIndicesAndTotal();
        clone.querySelector('input[type="text"]').focus();
    });

    rowsContainer.addEventListener('click', (e) => {
        const removeBtn = e.target.closest('.remove-expense-row');
        if (!removeBtn) return;
        const rows = rowsContainer.querySelectorAll('.expense-row');
        if (rows.length > 1) {
            removeBtn.closest('.expense-row').remove();
            updateIndicesAndTotal();
        }
    });

    rowsContainer.addEventListener('input', (e) => {
        if (e.target.classList.contains('expense-amount-input')) {
            updateIndicesAndTotal();
        }
    });

    updateIndicesAndTotal();
});
</script>
@endsection
