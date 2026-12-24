@extends('layouts.app')

@section('title', 'Admin Dashboard - Luxeshop POS')

@section('content')
<div class="page-header">
    <h1 class="page-title">Admin Dashboard</h1>
</div>

<!-- Financial Summary Grid -->
<div class="grid-4" style="margin-bottom: 1.5rem; display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 1.25rem;">
    <!-- Today's Sales -->
    <div class="glass-panel panel-body" style="border-left: 5px solid var(--accent-emerald); display: flex; align-items: center; justify-content: space-between;">
        <div>
            <p style="color: var(--text-muted); font-size: 0.85rem; font-weight: 500; margin-bottom: 0.25rem;">Today's Sales ({{ now()->format('M d, Y') }})</p>
            <h2 style="font-size: 1.5rem; font-weight: 800; color: var(--accent-emerald);">{{ $baseCurrency->symbol }}{{ number_format($todaySalesTotal ?? 0, 2) }}</h2>
            <span style="font-size: 0.75rem; color: var(--text-muted);">{{ $todaySalesCount ?? 0 }} transaction(s) today</span>
        </div>
    </div>

    <!-- Sales This Month -->
    <div class="glass-panel panel-body" style="border-left: 5px solid #38bdf8; display: flex; align-items: center; justify-content: space-between;">
        <div>
            <p style="color: var(--text-muted); font-size: 0.85rem; font-weight: 500; margin-bottom: 0.25rem;">Sales This Month ({{ now()->format('M Y') }})</p>
            <h2 style="font-size: 1.5rem; font-weight: 800; color: #38bdf8;">{{ $baseCurrency->symbol }}{{ number_format($monthSalesTotal ?? 0, 2) }}</h2>
            <span style="font-size: 0.75rem; color: var(--text-muted);">{{ $monthSalesCount ?? 0 }} transaction(s) this month</span>
        </div>
    </div>

    <!-- Sales Revenue -->
    <div class="glass-panel panel-body" style="border-left: 5px solid var(--primary); display: flex; align-items: center; justify-content: space-between;">
        <div>
            <p style="color: var(--text-muted); font-size: 0.85rem; font-weight: 500; margin-bottom: 0.25rem;">Total Sales Revenue</p>
            <h2 style="font-size: 1.5rem; font-weight: 800; color: var(--text-main);">{{ $baseCurrency->symbol }}{{ number_format($totalSales, 2) }}</h2>
        </div>
    </div>

    <!-- Expenses (incl. Approved Payroll) -->
    <div class="glass-panel panel-body" style="border-left: 5px solid var(--accent-coral); display: flex; align-items: center; justify-content: space-between;">
        <div>
            <p style="color: var(--text-muted); font-size: 0.85rem; font-weight: 500; margin-bottom: 0.25rem;">Total Operating Expenses (Incl. Salaries)</p>
            <h2 style="font-size: 1.5rem; font-weight: 800; color: var(--text-main);">{{ $baseCurrency->symbol }}{{ number_format($totalExpenses, 2) }}</h2>
            @if(($payrollExpenseAmount ?? 0) > 0)
                <span style="font-size: 0.75rem; color: var(--text-muted);">Payroll/Salaries: {{ $baseCurrency->symbol }}{{ number_format($payrollExpenseAmount, 2) }}</span>
            @endif
        </div>
    </div>
</div>

<div class="grid-4" style="margin-bottom: 2rem; display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 1.25rem;">
    <!-- Peak Sales Day -->
    <div class="glass-panel panel-body" style="border-left: 5px solid #f59e0b; display: flex; align-items: center; justify-content: space-between;">
        <div>
            <p style="color: var(--text-muted); font-size: 0.85rem; font-weight: 500; margin-bottom: 0.25rem;">Peak Sales Day</p>
            @if(!empty($peakWeekday))
                <h2 style="font-size: 1.5rem; font-weight: 800; color: #fbbf24;">{{ $peakWeekday['day'] }}</h2>
                <span style="font-size: 0.75rem; color: var(--text-muted);">
                    {{ $baseCurrency->symbol }}{{ number_format($peakWeekday['total'], 2) }} across {{ $peakWeekday['count'] }} sale(s)
                </span>
            @else
                <h2 style="font-size: 1.5rem; font-weight: 800; color: var(--text-muted);">No Sales Yet</h2>
                <span style="font-size: 0.75rem; color: var(--text-muted);">Peak day highlights automatically</span>
            @endif
        </div>
    </div>

    <!-- Outstanding Customer Debts -->
    <div class="glass-panel panel-body" style="border-left: 5px solid var(--accent-amber); display: flex; align-items: center; justify-content: space-between;">
        <div>
            <p style="color: var(--text-muted); font-size: 0.85rem; font-weight: 500; margin-bottom: 0.25rem;">Outstanding Customer Debts</p>
            <h2 style="font-size: 1.6rem; font-weight: 800; color: var(--accent-amber);">{{ $baseCurrency->symbol }}{{ number_format($totalOutstandingDebts, 2) }}</h2>
            <span style="font-size: 0.75rem; color: var(--text-muted);">{{ $debtorsCount }} unpaid debtor sale(s)</span>
        </div>
    </div>

    @can('view-financials')
    <!-- COGS -->
    <div class="glass-panel panel-body" style="border-left: 5px solid #6366f1; display: flex; align-items: center; justify-content: space-between;">
        <div>
            <p style="color: var(--text-muted); font-size: 0.85rem; font-weight: 500; margin-bottom: 0.25rem;">Cost of Goods Sold (COGS)</p>
            <h2 style="font-size: 1.6rem; font-weight: 800; color: var(--text-main);">{{ $baseCurrency->symbol }}{{ number_format($totalCogs, 2) }}</h2>
        </div>
    </div>

    <!-- Net Profit -->
    <div class="glass-panel panel-body" style="border-left: 5px solid var(--accent-emerald); display: flex; align-items: center; justify-content: space-between;">
        <div>
            <p style="color: var(--text-muted); font-size: 0.85rem; font-weight: 500; margin-bottom: 0.25rem;">Net Operating Profit</p>
            <h2 style="font-size: 1.6rem; font-weight: 800; color: {{ $netProfit >= 0 ? 'var(--accent-emerald)' : 'var(--accent-coral)' }};">
                {{ $baseCurrency->symbol }}{{ number_format($netProfit, 2) }}
            </h2>
            @if(($salariesPayableAmount ?? 0) > 0 || ($payrollStatutoryPayableAmount ?? 0) > 0)
                <span style="font-size: 0.74rem; color: var(--accent-amber);">
                    Unpaid Salaries: {{ $baseCurrency->symbol }}{{ number_format($salariesPayableAmount ?? 0, 2) }}
                    @if(($payrollStatutoryPayableAmount ?? 0) > 0)
                        &bull; PAYE/NSSF Payable: {{ $baseCurrency->symbol }}{{ number_format($payrollStatutoryPayableAmount ?? 0, 2) }}
                    @endif
                </span>
            @endif
        </div>
    </div>
    @endcan
</div>

<!-- Dine-In vs Takeaway Analytics Card -->
@php
    $ot = $orderTypeStats ?? ['dine_in_count' => 0, 'dine_in_total' => 0, 'dine_in_pct' => 0, 'takeaway_count' => 0, 'takeaway_total' => 0, 'takeaway_pct' => 0];
@endphp
<div class="glass-panel panel-body" style="margin-bottom: 2rem; border-left: 5px solid var(--accent-emerald);">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 0.85rem;">
        <div>
            <h3 style="font-size: 1.05rem; font-weight: 700; color: var(--text-main); margin: 0;">Dine-In vs Takeaway Orders</h3>
            <p style="font-size: 0.8rem; color: var(--text-muted); margin: 0.2rem 0 0 0;">Live order split comparing seated Dine-In service against Takeaway orders.</p>
        </div>
        <div style="display: flex; gap: 0.75rem; flex-wrap: wrap; font-size: 0.82rem;">
            <span style="padding: 0.3rem 0.7rem; border-radius: 999px; background: rgba(16, 185, 129, 0.14); color: #34d399; font-weight: 700;">
                Dine In: {{ $ot['dine_in_count'] }} ({{ $ot['dine_in_pct'] }}%) &bull; {{ $baseCurrency->symbol }}{{ number_format($ot['dine_in_total'], 2) }}
            </span>
            <span style="padding: 0.3rem 0.7rem; border-radius: 999px; background: rgba(245, 158, 11, 0.14); color: #fbbf24; font-weight: 700;">
                Takeaway: {{ $ot['takeaway_count'] }} ({{ $ot['takeaway_pct'] }}%) &bull; {{ $baseCurrency->symbol }}{{ number_format($ot['takeaway_total'], 2) }}
            </span>
        </div>
    </div>
    <div style="width: 100%; height: 12px; border-radius: 999px; background: rgba(148, 163, 184, 0.18); overflow: hidden; display: flex;">
        <div style="width: {{ $ot['dine_in_pct'] }}%; background: #10b981; transition: width 0.3s ease;" title="Dine In {{ $ot['dine_in_pct'] }}%"></div>
        <div style="width: {{ $ot['takeaway_pct'] }}%; background: #f59e0b; transition: width 0.3s ease;" title="Takeaway {{ $ot['takeaway_pct'] }}%"></div>
    </div>
</div>

<!-- Visual Analytics Charts Grid -->
<div class="grid-2" style="margin-bottom: 2rem; gap: 1.5rem; display: grid; grid-template-columns: 2fr 1fr;">
    <!-- Sales Revenue Line Trend -->
    <div class="glass-panel panel-body" style="padding: 1.5rem; display: flex; flex-direction: column; gap: 1rem; min-height: 350px;">
        <div style="border-bottom: 1px solid var(--card-border); padding-bottom: 0.5rem; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.5rem;">
            <div>
                <h3 id="sales-trend-title" style="font-size: 1.05rem; font-weight: 700; color: var(--text-main);">Sales Revenue Trend ({{ $trendMeta['label'] ?? 'Last 15 Days' }})</h3>
                <span id="sales-trend-subtitle" style="font-size: 0.75rem; color: var(--text-muted);">{{ $trendMeta['subtitle'] ?? 'Daily cumulative volume' }}</span>
                <span id="sales-trend-peak-badge" style="margin-left: 0.5rem; font-size: 0.72rem; font-weight: 700; padding: 0.14rem 0.5rem; border-radius: 999px; background: rgba(245, 158, 11, 0.16); color: #fbbf24; border: 1px solid rgba(245, 158, 11, 0.35); {{ !empty($peakTrendPoint) ? '' : 'display:none;' }}">
                    Peak: {{ $peakTrendPoint['date'] ?? '' }} ({{ $baseCurrency->symbol }}{{ number_format($peakTrendPoint['total'] ?? 0, 2) }})
                </span>
            </div>
            <select id="trend-range-select" class="form-input" style="width: auto; padding: 0.35rem 0.65rem; font-size: 0.8rem; font-weight: 600;" aria-label="Sales Trend Range">
                @foreach(($trendOptions ?? []) as $optKey => $opt)
                    <option value="{{ $optKey }}" {{ ($trendRange ?? '15d') === $optKey ? 'selected' : '' }}>{{ $opt['label'] }}</option>
                @endforeach
            </select>
        </div>
        <div style="flex-grow: 1; position: relative;">
            <canvas id="salesTrendChart" style="width: 100%; height: 100%; min-height: 250px;"></canvas>
        </div>
    </div>

    <!-- Product Category Doughnut Share -->
    <div class="glass-panel panel-body" style="padding: 1.5rem; display: flex; flex-direction: column; gap: 1rem; min-height: 350px;">
        <div style="border-bottom: 1px solid var(--card-border); padding-bottom: 0.5rem;">
            <h3 style="font-size: 1.05rem; font-weight: 700; color: var(--text-main);">Sales by Product Category</h3>
        </div>
        <div style="flex-grow: 1; position: relative; display: flex; align-items: center; justify-content: center;">
            <canvas id="categorySalesChart" style="max-width: 250px; max-height: 250px;"></canvas>
        </div>
    </div>
</div>

<!-- Admin Yield & Margin Correlation Panel -->
@can('view-financials')
@php
    $ycSummary = $yieldCorrelation['summary'] ?? ['total_raw_spend' => 0, 'total_linked_revenue' => 0, 'overall_margin_pct' => 0, 'flagged_count' => 0];
    $ycRows = $yieldCorrelation['ingredientRows'] ?? [];
    $ycExpRows = $yieldCorrelation['expenseVsSalesRows'] ?? [];
@endphp
<div class="glass-panel" style="margin-bottom: 2rem; overflow: hidden; border-top: 3px solid var(--primary);">
    <div class="panel-body" style="border-bottom: 1px solid var(--card-border); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem;">
        <div>
            <h2 style="font-size: 1.15rem; font-weight: 700; color: var(--text-main);">Yield, Expense &amp; Margin Correlation (Last 30 Days)</h2>
            <p style="color: var(--text-muted); font-size: 0.82rem; margin-top: 0.2rem;">
                Compares raw ingredient spend (e.g., Meat, Goat, Produce) against expected portions, POS portions sold, and actual revenue to flag leakage or margin squeeze.
            </p>
        </div>
        <div style="display: flex; gap: 0.75rem; flex-wrap: wrap; font-size: 0.8rem;">
            <span style="padding: 0.3rem 0.65rem; border-radius: 999px; background: rgba(99, 102, 241, 0.14); color: #a5b4fc; font-weight: 700;">
                Raw Spend: {{ $baseCurrency->symbol }}{{ number_format($ycSummary['total_raw_spend'], 2) }}
            </span>
            <span style="padding: 0.3rem 0.65rem; border-radius: 999px; background: rgba(16, 185, 129, 0.14); color: #34d399; font-weight: 700;">
                Linked Revenue: {{ $baseCurrency->symbol }}{{ number_format($ycSummary['total_linked_revenue'], 2) }} ({{ $ycSummary['overall_margin_pct'] }}% margin)
            </span>
            @if($ycSummary['flagged_count'] > 0)
                <span style="padding: 0.3rem 0.65rem; border-radius: 999px; background: rgba(239, 68, 68, 0.16); color: #fca5a5; font-weight: 700;">
                    {{ $ycSummary['flagged_count'] }} Flagged Item(s)
                </span>
            @endif
        </div>
    </div>

    <div class="custom-table-container" style="max-height: 300px; overflow-y: auto;">
        <table class="custom-table">
            <thead>
                <tr>
                    <th>Ingredient / Input</th>
                    <th>Linked Dishes</th>
                    <th>Raw Qty In (30d)</th>
                    <th>Raw Spend</th>
                    <th>Expected Portions</th>
                    <th>Portions Sold</th>
                    <th>Linked Revenue</th>
                    <th>Margin / Verdict</th>
                </tr>
            </thead>
            <tbody>
                @forelse($ycRows as $row)
                    <tr>
                        <td><strong>{{ $row['ingredient_name'] }}</strong></td>
                        <td style="font-size: 0.8rem; color: var(--text-muted);">{{ $row['linked_dishes'] }}</td>
                        <td>{{ number_format($row['raw_qty_in'], 2) }} {{ $row['unit'] }}</td>
                        <td>{{ $baseCurrency->symbol }}{{ number_format($row['raw_cost_ugx'], 2) }}</td>
                        <td>{{ number_format($row['expected_portions'], 1) }}</td>
                        <td><strong>{{ number_format($row['actual_portions_sold'], 1) }}</strong></td>
                        <td style="font-weight: 700; color: var(--accent-emerald);">{{ $baseCurrency->symbol }}{{ number_format($row['revenue_ugx'], 2) }}</td>
                        <td>
                            @php
                                $badgeBg = $row['status'] === 'leakage' ? 'rgba(239, 68, 68, 0.16)' : ($row['status'] === 'squeeze' ? 'rgba(245, 158, 11, 0.16)' : ($row['status'] === 'healthy' ? 'rgba(16, 185, 129, 0.16)' : 'rgba(148, 163, 184, 0.15)'));
                                $badgeCol = $row['status'] === 'leakage' ? '#fca5a5' : ($row['status'] === 'squeeze' ? '#fbbf24' : ($row['status'] === 'healthy' ? '#34d399' : '#94a3b8'));
                            @endphp
                            <span style="font-size: 0.74rem; font-weight: 700; padding: 0.2rem 0.55rem; border-radius: 999px; background: {{ $badgeBg }}; color: {{ $badgeCol }};">
                                {{ $row['verdict_label'] }} ({{ $row['margin_pct'] }}%)
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" style="text-align: center; color: var(--text-muted); padding: 1.25rem;">
                            Link ingredients to menu recipes in <strong>Menu, Modifiers &amp; BOM</strong> and log deliveries or expenses to track portion-to-money correlation.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if(!empty($ycExpRows))
        <div class="panel-body" style="border-top: 1px solid var(--card-border); display: flex; gap: 0.6rem; flex-wrap: wrap; align-items: center;">
            <span style="font-size: 0.78rem; font-weight: 700; color: var(--text-muted);">30-Day Expense vs Sales Share ({{ $baseCurrency->symbol }}{{ number_format($yieldCorrelation['totalSales30d'] ?? 0, 2) }} sales):</span>
            @foreach($ycExpRows as $expRow)
                <span style="font-size: 0.76rem; padding: 0.25rem 0.6rem; border-radius: 8px; border: 1px solid var(--card-border); background: rgba(255,255,255,0.03);">
                    <strong>{{ $expRow['category'] }}</strong>: {{ $baseCurrency->symbol }}{{ number_format($expRow['expense_amount'], 0) }} ({{ $expRow['share_of_revenue_pct'] }}% of rev)
                </span>
            @endforeach
        </div>
    @endif
</div>
@endcan

<!-- Low Stock Alerts -->
@if($lowStockProducts->isNotEmpty())
<div class="glass-panel" style="margin-bottom: 2rem; border-color: rgba(239, 68, 68, 0.3); background: rgba(239, 68, 68, 0.02);">
    <div class="panel-body" style="border-bottom: 1px solid rgba(239, 68, 68, 0.15); display: flex; align-items: center; justify-content: space-between; gap: 0.5rem;">
        <h2 style="font-size: 1.15rem; font-weight: 700; color: #fca5a5;">Low Stock Alerts</h2>
        <span style="font-size: 0.78rem; font-weight: 600; color: #fca5a5;">{{ $lowStockProducts->count() }} item(s)</span>
    </div>
    <div class="custom-table-container" style="max-height: 320px; overflow-y: auto;">
        <table class="custom-table">
            <thead style="position: sticky; top: 0; background: var(--card-bg, #0f172a); z-index: 1;">
                <tr>
                    <th>Product</th>
                    <th>Branch</th>
                    <th>SKU</th>
                    <th>Category</th>
                    <th>Available Stock</th>
                    <th>Alert Limit</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                @foreach($lowStockProducts as $prod)
                    <tr>
                        <td><strong>{{ $prod->name }}</strong></td>
                        <td>
                            @if($prod->branch)
                                <span style="font-size: 0.75rem; font-weight: 600; background: rgba(139, 92, 246, 0.1); color: var(--primary); padding: 0.15rem 0.4rem; border-radius: 4px;">
                                    📍 {{ $prod->branch->name }}
                                </span>
                            @else
                                <span style="font-size: 0.75rem; color: var(--text-muted);">All Branches</span>
                            @endif
                        </td>
                        <td><code>{{ $prod->sku }}</code></td>
                        <td>{{ $prod->category }}</td>
                        <td><span class="badge badge-cancelled">{{ $prod->quantity }} left</span></td>
                        <td>{{ $prod->low_stock_threshold }}</td>
                        <td>
                            <a href="{{ route('products.index') }}" style="color: var(--primary); text-decoration: none; font-size: 0.85rem; font-weight: 600;">Restock</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

<!-- Grid 2: Statistics rankings -->
<div class="grid-2" style="margin-bottom: 2rem;">
    <!-- Top Products -->
    <div class="glass-panel">
        <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
            <h2 style="font-size: 1.1rem; font-weight: 700; color: var(--text-main);">Top Selling Products</h2>
        </div>
        <div class="custom-table-container">
            <table class="custom-table">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th>Qty Sold</th>
                        <th>Revenue</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($topProducts as $item)
                        <tr>
                            <td>
                                <div><strong>{{ $item->name }}</strong></div>
                                <div style="font-size: 0.75rem; color: var(--text-muted);">{{ $item->sku }}</div>
                            </td>
                            <td>{{ $item->total_qty }} unit(s)</td>
                            <td style="font-weight: 600; color: var(--primary-hover);">{{ $baseCurrency->symbol }}{{ number_format($item->total_revenue, 2) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3" style="text-align: center; color: var(--text-muted); padding: 1.5rem;">No sales data available.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Top Sellers / Cashiers -->
    <div class="glass-panel">
        <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
            <h2 style="font-size: 1.1rem; font-weight: 700; color: var(--text-main);">Top Sellers (Cashiers)</h2>
        </div>
        <div class="custom-table-container">
            <table class="custom-table">
                <thead>
                    <tr>
                        <th>Seller Name</th>
                        <th>Ticket Count</th>
                        <th>Total Volume</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($topSellers as $seller)
                        <tr>
                            <td><strong>{{ $seller->name }}</strong></td>
                            <td>{{ $seller->sales_count }} tickets</td>
                            <td style="font-weight: 600; color: var(--accent-emerald);">{{ $baseCurrency->symbol }}{{ number_format($seller->total_revenue, 2) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3" style="text-align: center; color: var(--text-muted); padding: 1.5rem;">No sales data available.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Outstanding Customer Debts & Credit Directory -->
<div class="glass-panel" style="margin-bottom: 2rem; border-color: rgba(245, 158, 11, 0.3);">
    <div class="panel-body" style="border-bottom: 1px solid var(--card-border); display: flex; justify-content: space-between; align-items: center;">
        <div>
            <h2 style="font-size: 1.15rem; font-weight: 700; color: var(--text-main);">Outstanding Customer Debts Directory</h2>
            <p style="font-size: 0.8rem; color: var(--text-muted); margin-top: 0.25rem;">Customers with unpaid credit orders and outstanding balances.</p>
        </div>
        <a href="{{ route('reports.index') }}" class="btn-secondary" style="font-size: 0.8rem; text-decoration: none;">View Debtors Report</a>
    </div>
    <div class="custom-table-container">
        <table class="custom-table">
            <thead>
                <tr>
                    <th>Sale ID</th>
                    <th>Debtor Name</th>
                    <th>Contact Phone</th>
                    <th>Cashier</th>
                    <th>Order Total</th>
                    <th>Amount Paid</th>
                    <th>Debt Balance</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($unpaidSales as $debtSale)
                    @php $debtBal = $debtSale->total - $debtSale->amount_paid; @endphp
                    <tr>
                        <td><strong>#{{ $debtSale->id }}</strong></td>
                        <td><strong style="color: var(--text-main);">{{ $debtSale->customer_name ?: 'Unknown Customer' }}</strong></td>
                        <td><span>{{ $debtSale->customer_phone ?: 'N/A' }}</span></td>
                        <td>{{ $debtSale->user->name ?? 'System' }}</td>
                        <td>{{ $baseCurrency->symbol }}{{ number_format($debtSale->total, 2) }}</td>
                        <td>{{ $baseCurrency->symbol }}{{ number_format($debtSale->amount_paid, 2) }}</td>
                        <td style="font-weight: 700; color: var(--accent-amber);">{{ $baseCurrency->symbol }}{{ number_format($debtBal, 2) }}</td>
                        <td><span class="badge badge-pending">UNPAID DEBT</span></td>
                        <td style="display: flex; gap: 0.35rem; align-items: center;">
                            <form action="{{ route('sales.settle-debt', $debtSale) }}" method="POST" onsubmit="return confirm('Mark debt for Sale #{{ $debtSale->id }} as fully settled?');" style="margin: 0;">
                                @csrf
                                <button type="submit" class="btn-primary" style="padding: 0.3rem 0.6rem; font-size: 0.75rem; width: auto; background: var(--accent-emerald); border: none;">Settle Debt</button>
                            </form>
                            @if(in_array(auth()->user()->role, ['admin', 'manager'], true))
                                <a href="{{ route('pos', ['edit_sale' => $debtSale->id]) }}" class="btn-secondary" style="padding: 0.3rem 0.6rem; font-size: 0.75rem; text-decoration: none; color: #f59e0b; border-color: rgba(245, 158, 11, 0.4); display: inline-flex; align-items: center; gap: 0.2rem;">
                                    ✏️ Edit Sale
                                </a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" style="text-align: center; color: var(--text-muted); padding: 1.5rem;">No active customer debts recorded.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<!-- Grid 2: Recent transactions -->
<div class="grid-2" style="margin-bottom: 3rem;">
    <!-- Recent Sales -->
    <div class="glass-panel">
        <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
            <h2 style="font-size: 1.1rem; font-weight: 700; color: var(--text-main);">Recent Sales</h2>
        </div>
        <div class="custom-table-container">
            <table class="custom-table">
                <thead>
                    <tr>
                        <th>Sale ID</th>
                        <th>Branch</th>
                        <th>Customer</th>
                        <th>Total</th>
                        <th>Payment Method</th>
                        @if(in_array(auth()->user()->role, ['admin', 'manager'], true))
                            <th>Action</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse($recentSales as $sale)
                        <tr>
                            <td><strong>#{{ $sale->id }}</strong><div style="font-size: 0.7rem; color: var(--text-muted);">{{ $sale->created_at->diffForHumans() }}</div></td>
                            <td>
                                @if($sale->branch)
                                    <span style="font-size: 0.75rem; font-weight: 600; background: rgba(139, 92, 246, 0.1); color: var(--primary); padding: 0.15rem 0.4rem; border-radius: 4px;">
                                        📍 {{ $sale->branch->name }}
                                    </span>
                                @else
                                    <span style="font-size: 0.75rem; color: var(--text-muted);">Main</span>
                                @endif
                            </td>
                            <td>
                                <div>{{ $sale->customer_name ?: 'Walk-in Customer' }}</div>
                                @if($sale->served_by_name)
                                    <div style="font-size: 0.72rem; color: var(--text-muted);">Served by: {{ $sale->served_by_name }}</div>
                                @endif
                            </td>
                            <td style="font-weight: 600; color: var(--primary-hover);">{{ $baseCurrency->symbol }}{{ number_format($sale->total, 2) }}</td>
                            <td>
                                @if($sale->payment_method === 'debt')
                                    <span class="badge badge-pending">DEBT</span>
                                @else
                                    <span class="badge badge-received">{{ strtoupper($sale->payment_method) }}</span>
                                @endif
                            </td>
                            @if(in_array(auth()->user()->role, ['admin', 'manager'], true))
                                <td>
                                    <div style="display: flex; gap: 0.35rem; align-items: center;">
                                        <a href="{{ route('pos', ['edit_sale' => $sale->id]) }}" class="btn-secondary" style="padding: 0.2rem 0.45rem; font-size: 0.72rem; text-decoration: none; color: #f59e0b; border-color: rgba(245, 158, 11, 0.4); display: inline-flex; align-items: center; gap: 0.2rem;">
                                            ✏️ Edit
                                        </a>
                                        @if(auth()->user()->role === 'admin')
                                            <button type="button" class="btn-secondary" onclick="openSoftDeleteModal({{ $sale->id }}, '{{ $baseCurrency->symbol }}{{ number_format($sale->total, 2) }}', '{{ addslashes($sale->customer_name ?: 'Walk-in Customer') }}', '{{ $sale->created_at->format('Y-m-d H:i') }}')" style="padding: 0.2rem 0.45rem; font-size: 0.72rem; color: #ef4444; border-color: rgba(239, 68, 68, 0.4); display: inline-flex; align-items: center; gap: 0.2rem; cursor: pointer;" title="Soft delete transaction with audit authentication">
                                                🗑️ Delete
                                            </button>
                                        @endif
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ in_array(auth()->user()->role, ['admin', 'manager'], true) ? 6 : 5 }}" style="text-align: center; color: var(--text-muted); padding: 1.5rem;">No sales transacted.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Recent Expenses -->
    <div class="glass-panel">
        <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
            <h2 style="font-size: 1.1rem; font-weight: 700; color: var(--text-main);">Recent Expenses</h2>
        </div>
        <div class="custom-table-container">
            <table class="custom-table">
                <thead>
                    <tr>
                        <th>Category</th>
                        <th>Description</th>
                        <th>Amount</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($recentExpenses as $exp)
                        <tr>
                            <td>
                                <span class="badge" style="background: rgba(255,255,255,0.05); color: var(--text-main); border: 1px solid var(--card-border);">
                                    {{ strtoupper($exp->category) }}
                                </span>
                                <div style="font-size: 0.7rem; color: var(--text-muted); margin-top: 0.25rem;">{{ $exp->expense_date->format('Y-m-d') }}</div>
                            </td>
                            <td>{{ $exp->description ?: 'N/A' }}</td>
                            <td style="font-weight: 600; color: #fca5a5;">{{ $baseCurrency->symbol }}{{ number_format($exp->amount, 2) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3" style="text-align: center; color: var(--text-muted); padding: 1.5rem;">No expenses logged.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        // 1. Sales Trend Line Chart
        const salesTrendRaw = @json($salesTrend);
        let peakIdx = @json($peakTrendIndex);
        const currencySymbol = @json($baseCurrency->symbol);
        const buildPointColors = (items, pIdx) => items.map((_, idx) => idx === pIdx ? '#f59e0b' : '#6366f1');
        const buildPointRadii = (items, pIdx) => items.map((_, idx) => idx === pIdx ? 7 : 4);

        const labels = salesTrendRaw.map(item => item.date);
        const data = salesTrendRaw.map(item => parseFloat(item.total));

        const ctx1 = document.getElementById('salesTrendChart').getContext('2d');
        const salesTrendChart = new Chart(ctx1, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Sales ({{ $baseCurrency->symbol }})',
                    data: data,
                    borderColor: '#6366f1',
                    backgroundColor: 'rgba(99, 102, 241, 0.15)',
                    borderWidth: 3,
                    fill: true,
                    tension: 0.35,
                    pointBackgroundColor: buildPointColors(salesTrendRaw, peakIdx),
                    pointBorderColor: buildPointColors(salesTrendRaw, peakIdx),
                    pointRadius: buildPointRadii(salesTrendRaw, peakIdx),
                    pointHoverRadius: 8
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false }
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { color: 'var(--text-muted)', font: { size: 10 } }
                    },
                    y: {
                        grid: { color: 'rgba(255, 255, 255, 0.05)' },
                        ticks: { color: 'var(--text-muted)', font: { size: 10 } }
                    }
                }
            }
        });

        const trendSelect = document.getElementById('trend-range-select');
        const trendTitleEl = document.getElementById('sales-trend-title');
        const trendSubtitleEl = document.getElementById('sales-trend-subtitle');
        const trendPeakBadge = document.getElementById('sales-trend-peak-badge');
        trendSelect?.addEventListener('change', async () => {
            const range = trendSelect.value;
            try {
                const res = await fetch(`{{ route('sales') }}?trend_range=${encodeURIComponent(range)}`, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                if (!res.ok) return;
                const payload = await res.json();
                const items = Array.isArray(payload.salesTrend) ? payload.salesTrend : [];
                const nextPeakIdx = payload.peakTrendIndex ?? null;
                salesTrendChart.data.labels = items.map(i => i.date);
                salesTrendChart.data.datasets[0].data = items.map(i => parseFloat(i.total || 0));
                salesTrendChart.data.datasets[0].pointBackgroundColor = buildPointColors(items, nextPeakIdx);
                salesTrendChart.data.datasets[0].pointBorderColor = buildPointColors(items, nextPeakIdx);
                salesTrendChart.data.datasets[0].pointRadius = buildPointRadii(items, nextPeakIdx);
                salesTrendChart.update();
                if (trendTitleEl && payload.trendLabel) {
                    trendTitleEl.textContent = `Sales Revenue Trend (${payload.trendLabel})`;
                }
                if (trendSubtitleEl && payload.trendSubtitle) {
                    trendSubtitleEl.textContent = payload.trendSubtitle;
                }
                if (trendPeakBadge) {
                    if (payload.peakTrendPoint) {
                        trendPeakBadge.style.display = 'inline-block';
                        trendPeakBadge.textContent = `Peak: ${payload.peakTrendPoint.date} (${currencySymbol}${Number(payload.peakTrendPoint.total || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })})`;
                    } else {
                        trendPeakBadge.style.display = 'none';
                    }
                }
            } catch (e) {}
        });

        // 2. Category Sales Doughnut Chart
        const categoryRaw = @json($categorySales);
        const catLabels = categoryRaw.map(item => item.category);
        const catData = categoryRaw.map(item => parseFloat(item.total));

        const ctx2 = document.getElementById('categorySalesChart').getContext('2d');
        new Chart(ctx2, {
            type: 'doughnut',
            data: {
                labels: catLabels,
                datasets: [{
                    data: catData,
                    backgroundColor: [
                        '#6366f1', // Indigo
                        '#10b981', // Emerald
                        '#f59e0b', // Amber
                        '#ec4899', // Pink
                        '#8b5cf6', // Violet
                        '#3b82f6'  // Blue
                    ],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            color: 'var(--text-muted)',
                            font: { size: 10 },
                            padding: 8
                        }
                    }
                }
            }
        });
    });
</script>
@endsection
