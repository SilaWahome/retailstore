@extends('layouts.app')

@section('title', 'Settings - Retail POS')

@section('content')
<div class="page-header">
    <h1 class="page-title">Shop Settings</h1>
</div>

@include('partials.subscription_billing_card')

@if(isset($plans) && $plans->count() > 0)
<div class="glass-panel" style="margin-bottom: 1.5rem;">
    <div class="panel-body" style="border-bottom: 1px solid var(--card-border); display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 0.75rem;">
        <div>
            <h2 style="font-size: 1.15rem; font-weight: 800; margin: 0;">Subscription Package (SaaS-Managed)</h2>
            <p style="color: var(--text-muted); font-size: 0.82rem; margin-top: 0.25rem;">
                Your active package is locked by the SaaS platform. Request a change below to notify the SaaS Superadmin for approval.
            </p>
        </div>
        <span class="badge badge-received" style="text-transform: uppercase;">
            Current: {{ $tenant->plan->name ?? ucfirst($tenant->business_type ?? 'retail') }}
        </span>
    </div>
    <div class="panel-body" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem;">
        @foreach($plans as $plan)
            @php
                $isCurrent = (int) $tenant->current_plan_id === (int) $plan->id;
                $label = $plan->slug === 'hotel-starter' ? 'Simple Hotel Setup (' . $plan->name . ')' : $plan->name;
            @endphp
            <form action="{{ route('settings.business-mode') }}" method="POST" style="margin: 0; border: 1px solid {{ $isCurrent ? 'var(--primary)' : 'var(--card-border)' }}; background: {{ $isCurrent ? 'rgba(139, 92, 246, 0.08)' : 'rgba(255,255,255,0.02)' }}; border-radius: var(--radius-sm); padding: 1rem; display: flex; flex-direction: column; justify-content: space-between; gap: 0.75rem;">
                @csrf
                <input type="hidden" name="plan_id" value="{{ $plan->id }}">
                <div>
                    <div style="font-size: 0.72rem; font-weight: 700; text-transform: uppercase; color: var(--primary);">{{ $plan->business_type }}</div>
                    <div style="font-size: 0.98rem; font-weight: 800; color: var(--text-main); margin-top: 0.15rem;">{{ $label }}</div>
                    <p style="font-size: 0.76rem; color: var(--text-muted); margin-top: 0.35rem; line-height: 1.4;">{{ $plan->description }}</p>
                </div>
                <button type="submit" class="{{ $isCurrent ? 'btn-secondary' : 'btn-primary' }}" {{ $isCurrent ? 'disabled' : '' }} style="width: 100%; padding: 0.55rem; font-size: 0.8rem; font-weight: 700; cursor: {{ $isCurrent ? 'default' : 'pointer' }};">
                    {{ $isCurrent ? '✓ Active Package (Locked)' : 'Request Package Change' }}
                </button>
            </form>
        @endforeach
    </div>
</div>
@endif

<div class="grid-2">
    <!-- Shop configuration panel -->
    <div class="glass-panel">
        <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
            <h2 style="font-size: 1.25rem; font-weight: 700;">Business Details</h2>
            <p style="color: var(--text-muted); font-size: 0.85rem; margin-top: 0.25rem;">Modify store name, details, contact info, and upload logo (which is also used as site favicon and POS icon).</p>
        </div>
        <form action="{{ route('settings.update') }}" method="POST" enctype="multipart/form-data" class="panel-body" style="display: flex; flex-direction: column; gap: 1.25rem;">
            @csrf
            
            <div class="form-group">
                <label class="form-label" for="name">Shop Name *</label>
                <input class="form-input" type="text" id="name" name="name" required value="{{ old('name', $tenant->name) }}">
            </div>

            <div class="form-group">
                <label class="form-label" for="business_name">Business Legal Name</label>
                <input class="form-input" type="text" id="business_name" name="business_name" value="{{ old('business_name', $tenant->business_name) }}">
            </div>

            <div class="grid-3">
                <div class="form-group">
                    <label class="form-label" for="phone">Phone Number</label>
                    <input class="form-input" type="text" id="phone" name="phone" value="{{ old('phone', $tenant->phone) }}">
                </div>
                <div class="form-group">
                    <label class="form-label" for="location">Location / Address</label>
                    <input class="form-input" type="text" id="location" name="location" value="{{ old('location', $tenant->location) }}">
                </div>
                <div class="form-group">
                    <label class="form-label" for="tax_rate">Default Sales Tax Rate (%)</label>
                    <input class="form-input" type="number" step="0.01" min="0" max="100" id="tax_rate" name="tax_rate" value="{{ old('tax_rate', $tenant->tax_rate) }}" placeholder="e.g. 18.00">
                </div>
                <div class="form-group">
                    <label class="form-label" for="min_commission_sales">Min Sales for Server Commission ({{ $baseCurrency->symbol ?? 'UGX' }})</label>
                    <input class="form-input" type="number" step="100" min="0" id="min_commission_sales" name="min_commission_sales" value="{{ old('min_commission_sales', $tenant->effectiveMinCommissionSales()) }}" placeholder="300000">
                    <span style="font-size: 0.72rem; color: var(--text-muted);">Servers qualify for commission once their tickets reach this amount (default: 300,000).</span>
                </div>
            </div>

            <div class="grid-3" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 0.75rem;">
                <div class="form-group">
                    <label class="form-label" for="opening_time">Opening Time</label>
                    <input class="form-input" type="time" id="opening_time" name="opening_time" value="{{ old('opening_time', $tenant->effectiveOpeningTime()) }}">
                </div>
                <div class="form-group">
                    <label class="form-label" for="closing_time">Closing Time</label>
                    <input class="form-input" type="time" id="closing_time" name="closing_time" value="{{ old('closing_time', $tenant->effectiveClosingTime()) }}">
                </div>
                <div class="form-group">
                    <label class="form-label" for="off_day">Weekly Off Day</label>
                    @php $curOffDay = strtolower((string) old('off_day', $tenant->off_day ?: 'none')); @endphp
                    <select class="form-input" id="off_day" name="off_day">
                        <option value="none" {{ $curOffDay === 'none' ? 'selected' : '' }}>No Weekly Off Day (Open 7 Days)</option>
                        @foreach(['monday','tuesday','wednesday','thursday','friday','saturday','sunday'] as $dayOpt)
                            <option value="{{ $dayOpt }}" {{ $curOffDay === $dayOpt ? 'selected' : '' }}>{{ ucfirst($dayOpt) }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="brand_color">Brand Theme Colors (Primary & Accent Combo)</label>
                <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.75rem; margin-bottom: 0.5rem;">
                    <label style="display:flex;align-items:center;gap:0.4rem;font-size:0.78rem;color:var(--text-muted);">
                        <span>Primary</span>
                        <input type="color" id="brand_color" name="brand_color" value="{{ old('brand_color', $tenant->brand_color ?: '#10b981') }}" style="width: 44px; height: 34px; border: 1px solid var(--card-border); border-radius: 8px; padding: 2px; background: transparent; cursor: pointer;">
                    </label>
                    <label style="display:flex;align-items:center;gap:0.4rem;font-size:0.78rem;color:var(--text-muted);">
                        <span>Accent</span>
                        <input type="color" id="brand_secondary_color" name="brand_secondary_color" value="{{ old('brand_secondary_color', $tenant->brand_secondary_color ?: '#f59e0b') }}" style="width: 44px; height: 34px; border: 1px solid var(--card-border); border-radius: 8px; padding: 2px; background: transparent; cursor: pointer;">
                    </label>
                </div>
                <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem;">
                    @foreach([
                        ['#10b981', '#f59e0b', 'Emerald & Amber'],
                        ['#111827', '#64748b', 'Black & White'],
                        ['#8b5cf6', '#10b981', 'Violet & Emerald'],
                        ['#2563eb', '#f59e0b', 'Royal Blue & Gold'],
                        ['#dc2626', '#1e293b', 'Crimson & Slate'],
                        ['#0d9488', '#fb7185', 'Teal & Coral'],
                    ] as [$pHex, $sHex, $cname])
                        <button type="button" onclick="document.getElementById('brand_color').value='{{ $pHex }}'; document.getElementById('brand_secondary_color').value='{{ $sHex }}';" style="display: inline-flex; align-items: center; gap: 0.35rem; padding: 0.3rem 0.6rem; border-radius: 999px; border: 1px solid var(--card-border); background: rgba(255,255,255,0.03); color: var(--text-main); font-size: 0.72rem; font-weight: 600; cursor: pointer;">
                            <span style="width: 12px; height: 12px; border-radius: 50%; background: {{ $pHex }}; display: inline-block;"></span>
                            <span style="width: 12px; height: 12px; border-radius: 50%; background: {{ $sHex }}; display: inline-block;"></span>
                            <span>{{ $cname }}</span>
                        </button>
                    @endforeach
                </div>
                <p style="font-size: 0.72rem; color: var(--text-muted); margin-top: 0.35rem;">Choose a preset combo or custom colors for your buttons, POS categories, and highlights.</p>
            </div>

            <div class="form-group" style="display: flex; align-items: center; gap: 1.5rem; border: 1px solid var(--card-border); padding: 1rem; border-radius: var(--radius-sm); background: rgba(255,255,255,0.01);">
                <div style="width: 72px; height: 72px; border-radius: var(--radius-md); background: rgba(255,255,255,0.02); border: 1px solid var(--card-border); overflow: hidden; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                    @if($tenant->logo)
                        <img src="{{ asset('storage/' . $tenant->logo) }}" alt="Logo" style="width: 100%; height: 100%; object-fit: cover;">
                    @else
                        <span style="font-size: 0.9rem; color: var(--text-muted); font-weight: bold;">SHOP</span>
                    @endif
                </div>
                <div style="flex-grow: 1;">
                    <label class="form-label" for="logo" style="margin-bottom: 0.25rem; font-weight: 600;">Upload Shop Logo</label>
                    <input class="form-input" type="file" id="logo" name="logo" accept="image/*" style="padding: 0.4rem;">
                    <p style="font-size: 0.7rem; color: var(--text-muted); margin-top: 0.25rem;">This logo updates the app favicon and dashboard sidebar logo. Recommened size: 128x128px PNG.</p>
                </div>
            </div>

            <button type="submit" class="btn-primary" style="align-self: flex-start; width: auto; padding: 0.85rem 2rem;">Save Settings</button>
        </form>

        <!-- Locked Store Country & Base Currency -->
        @php
            $countryCfg = $tenant->countryConfig();
        @endphp
        <div class="glass-panel" style="margin-top: 1.5rem;">
            <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.5rem;">
                    <div>
                        <h3 style="font-size: 1.05rem; font-weight: 700; color: var(--text-main);">Store Country &amp; Base Currency</h3>
                        <p style="color: var(--text-muted); font-size: 0.8rem; margin-top: 0.25rem;">
                            Selected during store registration and permanently locked so statutory payroll, tax authorities, and accounting stay consistent.
                        </p>
                    </div>
                    <span class="badge" style="background: rgba(16, 185, 129, 0.16); color: #10b981; font-weight: 700;">
                        LOCKED AT SIGNUP
                    </span>
                </div>
            </div>

            <div class="panel-body" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 0.9rem; font-size: 0.88rem;">
                <div>
                    <div style="font-size: 0.75rem; color: var(--text-muted);">Registered Country</div>
                    <strong>{{ $countryCfg['name'] }} ({{ $countryCfg['code'] }})</strong>
                </div>
                <div>
                    <div style="font-size: 0.75rem; color: var(--text-muted);">Base Currency (Non-Editable)</div>
                    <strong>{{ $baseCurrency->code ?? $countryCfg['currency_code'] }} ({{ $baseCurrency->symbol ?? $countryCfg['currency_symbol'] }})</strong>
                </div>
                <div style="grid-column: 1 / -1;">
                    <div style="font-size: 0.75rem; color: var(--text-muted);">Tax &amp; Payroll Jurisdiction</div>
                    <strong>{{ $countryCfg['tax_authority'] }} — {{ $countryCfg['payroll_summary'] }}</strong>
                </div>
            </div>
        </div>

        <!-- Security & Account Password Card -->
        <div class="glass-panel" style="margin-top: 1.5rem;">
            <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
                <h3 style="font-size: 1.05rem; font-weight: 700; color: var(--text-main);">Account Security & Password</h3>
                <p style="color: var(--text-muted); font-size: 0.8rem; margin-top: 0.25rem;">Update your account password securely.</p>
            </div>
            <form action="{{ route('password.update') }}" method="POST" class="panel-body" style="display: flex; flex-direction: column; gap: 1rem;">
                @csrf
                <div class="form-group">
                    <label class="form-label" for="current_password">Current Password *</label>
                    <input class="form-input" type="password" id="current_password" name="current_password" required placeholder="••••••••" style="padding: 0.7rem;">
                </div>
                <div class="grid-2">
                    <div class="form-group">
                        <label class="form-label" for="new_password">New Password *</label>
                        <input class="form-input" type="password" id="new_password" name="new_password" required placeholder="Min 6 characters" style="padding: 0.7rem;">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="new_password_confirmation">Confirm Password *</label>
                        <input class="form-input" type="password" id="new_password_confirmation" name="new_password_confirmation" required placeholder="Re-enter password" style="padding: 0.7rem;">
                    </div>
                </div>
                <button type="submit" class="btn-primary" style="padding: 0.75rem 2rem; width: auto; align-self: flex-start; background: var(--primary); border: none;">Update Password</button>
            </form>
        </div>
    </div>

    <!-- Currency and Multicurrency Panel -->
    <div style="display: flex; flex-direction: column; gap: 1.5rem;">
        <!-- Currency List -->
        <div class="glass-panel">
            <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
                <h2 style="font-size: 1.25rem; font-weight: 700;">Currencies & Exchange Rates</h2>
                <p style="color: var(--text-muted); font-size: 0.85rem; margin-top: 0.25rem;">Accept checkout payments using different currencies dynamically scaled from the base exchange rate.</p>
            </div>
            
            <div class="custom-table-container">
                <table class="custom-table">
                    <thead>
                        <tr>
                            <th>Currency</th>
                            <th>Symbol</th>
                            <th>Exchange Rate</th>
                            <th>Role</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($currencies as $currency)
                            <tr>
                                <td><strong style="color: var(--text-main);">{{ $currency->code }}</strong></td>
                                <td><code>{{ $currency->symbol }}</code></td>
                                <td>
                                    @if($currency->is_base)
                                        1.0000 (Base)
                                    @else
                                        {{ number_format($currency->exchange_rate, 4) }}
                                    @endif
                                </td>
                                <td>
                                    <span class="badge {{ $currency->is_base ? 'badge-received' : 'badge-pending' }}">
                                        {{ $currency->is_base ? 'BASE' : 'ADDITIONAL' }}
                                    </span>
                                </td>
                                <td>
                                    <div style="display: flex; align-items: center; gap: 0.4rem;">
                                        @if(! $currency->is_base)
                                            <form action="{{ route('settings.delete-currency', $currency) }}" method="POST"
                                                  data-confirm-title="Delete Support Currency?"
                                                  data-confirm="Delete {{ $currency->code }} from your supported checkout currencies?"
                                                  data-confirm-ok="Okay, Delete"
                                                  data-confirm-tone="danger"
                                                  style="margin: 0;">
                                                @csrf
                                                <button type="submit" class="btn-secondary" style="color: #ef4444; border-color: rgba(239, 68, 68, 0.2); padding: 0.3rem 0.55rem; font-size: 0.78rem;">Delete</button>
                                            </form>
                                        @else
                                            <span style="font-size: 0.78rem; color: var(--accent-emerald); font-weight: 600;">✓ Locked Base</span>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Add Currency Form -->
        <div class="glass-panel">
            <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
                <h3 style="font-size: 1.05rem; font-weight: 700;">Add Support Currency</h3>
            </div>
            <form action="{{ route('settings.add-currency') }}" method="POST" class="panel-body" style="display: flex; flex-direction: column; gap: 1rem;">
                @csrf
                
                <div class="grid-2">
                    <div class="form-group">
                        <label class="form-label" for="code">Currency Code *</label>
                        <input class="form-input" type="text" id="code" name="code" required placeholder="e.g. KES" style="padding: 0.7rem;">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="symbol">Symbol *</label>
                        <input class="form-input" type="text" id="symbol" name="symbol" required placeholder="e.g. KSh" style="padding: 0.7rem;">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="exchange_rate">Exchange Rate (Relative to 1.00 Base) *</label>
                    <input class="form-input" type="number" step="0.0001" id="exchange_rate" name="exchange_rate" required placeholder="e.g. 130.0000" style="padding: 0.7rem;">
                    <p style="font-size: 0.7rem; color: var(--text-muted); margin-top: 0.25rem;">How many units of this currency equals 1.00 unit of your base currency.</p>
                </div>

                <button type="submit" class="btn-primary" style="padding: 0.75rem; font-size: 0.9rem;">Register Currency</button>
            </form>
        </div>
    </div>

    {{-- Role Access & Permissions (Owner / Admin Only) --}}
    @php $rolePerms = $tenant->rolePermissions(); @endphp
    <div id="role-permissions" class="glass-panel" style="margin-top: 2rem;">
        <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
            <h2 style="font-size: 1.15rem; font-weight: 700;">Role Access &amp; Permissions (Manager &amp; Cashier)</h2>
            <p style="color: var(--text-muted); font-size: 0.85rem; margin-top: 0.25rem;">
                Control what your Operations Manager and Cashiers can view or modify. Owner (Admin) always retains full access.
            </p>
        </div>
        <form action="{{ route('settings.role-permissions.update') }}" method="POST" class="panel-body" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 1.5rem;">
            @csrf
            <div style="display: flex; flex-direction: column; gap: 0.65rem;">
                <h3 style="font-size: 0.95rem; font-weight: 700; color: var(--primary);">Manager Role</h3>
                <label style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.85rem;">
                    <input type="checkbox" name="manager_view_operational_reports" value="1" {{ ($rolePerms['manager']['view_operational_reports'] ?? true) ? 'checked' : '' }}>
                    View operational reports (Sales, Staff Tickets, Inventory, Attendance)
                </label>
                <label style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.85rem;">
                    <input type="checkbox" name="manager_manage_inventory" value="1" {{ ($rolePerms['manager']['manage_inventory'] ?? true) ? 'checked' : '' }}>
                    Manage inventory, purchase orders &amp; perishables
                </label>
                <label style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.85rem;">
                    <input type="checkbox" name="manager_manage_users" value="1" {{ ($rolePerms['manager']['manage_users'] ?? true) ? 'checked' : '' }}>
                    Create &amp; manage non-admin staff accounts
                </label>
                <label style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.85rem;">
                    <input type="checkbox" name="manager_view_financial_statements" value="1" {{ ($rolePerms['manager']['view_financial_statements'] ?? false) ? 'checked' : '' }}>
                    View Balance Sheet, Net Profit (TPLA) &amp; Owner's Equity
                </label>
                <label style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.85rem;">
                    <input type="checkbox" name="manager_view_payroll" value="1" {{ ($rolePerms['manager']['view_payroll'] ?? false) ? 'checked' : '' }}>
                    View Payroll &amp; staff salaries
                </label>
                <label style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.85rem;">
                    <input type="checkbox" name="manager_delete_sales_expenses" value="1" {{ ($rolePerms['manager']['delete_sales_expenses'] ?? false) ? 'checked' : '' }}>
                    Delete paid sales or expenses
                </label>
            </div>

            <div style="display: flex; flex-direction: column; gap: 0.65rem;">
                <h3 style="font-size: 0.95rem; font-weight: 700; color: var(--accent-emerald);">Cashier Role</h3>
                <label style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.85rem;">
                    <input type="checkbox" name="cashier_edit_paid_receipts" value="1" {{ ($rolePerms['cashier']['edit_paid_receipts'] ?? false) ? 'checked' : '' }}>
                    Allow editing already-paid receipts
                </label>
                <label style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.85rem;">
                    <input type="checkbox" name="cashier_apply_discounts" value="1" {{ ($rolePerms['cashier']['apply_discounts'] ?? false) ? 'checked' : '' }}>
                    Allow applying POS discounts
                </label>
                <div class="form-group" style="margin: 0.25rem 0 0 0; max-width: 220px;">
                    <label class="form-label" style="font-size: 0.8rem;">Max Cashier Discount % (0 = no cap if enabled)</label>
                    <input class="form-input" type="number" step="0.5" min="0" max="100" name="cashier_max_discount_pct" value="{{ $rolePerms['cashier']['max_discount_pct'] ?? 0 }}">
                </div>
                <div style="margin-top: 0.5rem;">
                    <button type="submit" class="btn-primary">Save Role Permissions</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Mobile App View & Visibility Manager -->
@php $appCfg = $tenant ? $tenant->mobileAppConfig() : \App\Models\Tenant::DEFAULT_MOBILE_APP_CONFIG; @endphp
<div class="glass-panel" style="max-width: 1000px; margin: 2rem auto 0 auto; overflow: hidden;">
    <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
        <h2 style="font-size: 1.2rem; font-weight: 700;">Mobile App View &amp; Visibility Manager</h2>
        <p style="font-size: 0.85rem; color: var(--text-muted); margin-top: 0.25rem;">
            Control which sections Admins (Owner View) and Staff see inside the LuxeShop Android app. Changes apply on next app refresh or sign-in.
        </p>
    </div>
    <div class="panel-body">
        <form action="{{ route('settings.mobile-app.update') }}" method="POST" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 1.25rem;">
            @csrf
            <div style="display: flex; flex-direction: column; gap: 0.6rem;">
                <h3 style="font-size: 0.95rem; font-weight: 700; color: var(--primary);">Admin / Owner App Views</h3>
                <label style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.85rem;">
                    <input type="checkbox" name="owner_show_daily_sales" value="1" {{ ($appCfg['owner_show_daily_sales'] ?? true) ? 'checked' : '' }}>
                    Show Today's Sales KPI
                </label>
                <label style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.85rem;">
                    <input type="checkbox" name="owner_show_monthly_sales" value="1" {{ ($appCfg['owner_show_monthly_sales'] ?? true) ? 'checked' : '' }}>
                    Show This Month's Sales KPI
                </label>
                <label style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.85rem;">
                    <input type="checkbox" name="owner_show_expenses" value="1" {{ ($appCfg['owner_show_expenses'] ?? true) ? 'checked' : '' }}>
                    Show Expenses Summary &amp; Recent Expenses
                </label>
                <label style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.85rem;">
                    <input type="checkbox" name="owner_show_balance_sheet" value="1" {{ ($appCfg['owner_show_balance_sheet'] ?? true) ? 'checked' : '' }}>
                    Show Balance Sheet (Assets, Liabilities, Equity)
                </label>
                <label style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.85rem;">
                    <input type="checkbox" name="owner_show_staff_clockins" value="1" {{ ($appCfg['owner_show_staff_clockins'] ?? true) ? 'checked' : '' }}>
                    Show Today's Staff Clock-Ins
                </label>
                <label style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.85rem;">
                    <input type="checkbox" name="owner_show_staff_tickets" value="1" {{ ($appCfg['owner_show_staff_tickets'] ?? true) ? 'checked' : '' }}>
                    Show Staff Tickets &amp; Commission (Month)
                </label>
                <label style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.85rem;">
                    <input type="checkbox" name="owner_show_login_scans" value="1" {{ ($appCfg['owner_show_login_scans'] ?? true) ? 'checked' : '' }}>
                    Show Recent QR &amp; Login Scans
                </label>
            </div>

            <div style="display: flex; flex-direction: column; gap: 0.6rem;">
                <h3 style="font-size: 0.95rem; font-weight: 700; color: var(--accent-emerald);">Staff App Views</h3>
                <label style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.85rem;">
                    <input type="checkbox" name="staff_show_tickets" value="1" {{ ($appCfg['staff_show_tickets'] ?? true) ? 'checked' : '' }}>
                    Show My Tickets &amp; Commission Tab
                </label>
                <label style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.85rem;">
                    <input type="checkbox" name="staff_show_attendance_logs" value="1" {{ ($appCfg['staff_show_attendance_logs'] ?? true) ? 'checked' : '' }}>
                    Show My Attendance Logs Tab
                </label>
                <div style="margin-top: 0.75rem;">
                    <button type="submit" class="btn-primary">Save Mobile App Views</button>
                </div>
            </div>
        </form>
    </div>
</div>
@endsection
