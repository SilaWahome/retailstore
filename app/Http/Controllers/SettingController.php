<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\Currency;
use App\Models\Category;
use App\Models\SubscriptionPlan;
use App\Models\DiningArea;
use App\Models\RoomType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;

class SettingController extends Controller
{
    public function index()
    {
        $tenant = auth()->user()->tenant;
        $currencies = Currency::orderBy('code')->get();
        $baseCurrency = $currencies->where('is_base', true)->first() ?: $currencies->first();
        $plans = SubscriptionPlan::where('is_active', true)->orderBy('price_ugx')->get();
        return view('settings.index', compact('tenant', 'currencies', 'baseCurrency', 'plans'));
    }

    public function receiptSimulator()
    {
        $tenant = auth()->user()->tenant;
        $currencies = Currency::where('tenant_id', auth()->user()->tenant_id)->get();
        $baseCurrency = $currencies->where('is_base', true)->first() ?: $currencies->first();
        $servers = \App\Models\User::tenantServerNames($tenant?->id);
        $sampleReceiptNumber = \App\Models\Sale::formatReceiptNumber($tenant, 85);
        return view('settings.receipt_simulator', compact('tenant', 'baseCurrency', 'servers', 'sampleReceiptNumber'));
    }

    public function update(Request $request)
    {
        if ($request->isMethod('get')) {
            return redirect()->route('settings.index');
        }

        $tenant = auth()->user()->tenant;

        $request->validate([
            'name' => 'required|string|max:191',
            'business_name' => 'nullable|string|max:191',
            'phone' => 'nullable|string|max:20',
            'location' => 'nullable|string|max:191',
            'tax_rate' => 'nullable|numeric|min:0|max:100',
            'min_commission_sales' => 'nullable|numeric|min:0',
            'opening_time' => 'nullable|date_format:H:i',
            'closing_time' => 'nullable|date_format:H:i',
            'off_day' => 'nullable|in:none,monday,tuesday,wednesday,thursday,friday,saturday,sunday',
            'brand_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'brand_secondary_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'logo' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
        ]);

        $logoPath = $tenant->logo;
        if ($request->hasFile('logo')) {
            // Delete old logo if exists
            if ($logoPath) {
                Storage::disk('public')->delete($logoPath);
            }
            $logoPath = $request->file('logo')->store('logos', 'public');
        }

        $tenant->update([
            'name' => $request->name,
            'business_name' => $request->business_name,
            'phone' => $request->phone,
            'location' => $request->location,
            'tax_rate' => (float)$request->tax_rate,
            'min_commission_sales' => $request->filled('min_commission_sales')
                ? round((float) $request->input('min_commission_sales'), 2)
                : $tenant->effectiveMinCommissionSales(),
            'opening_time' => $request->opening_time ?: null,
            'closing_time' => $request->closing_time ?: null,
            'off_day' => ($request->off_day && $request->off_day !== 'none') ? strtolower($request->off_day) : null,
            'brand_color' => $request->brand_color ?: ($tenant->brand_color ?: '#8b5cf6'),
            'brand_secondary_color' => $request->brand_secondary_color ?: ($tenant->brand_secondary_color ?: '#f59e0b'),
            'logo' => $logoPath,
        ]);

        return redirect()->route('settings.index')->with('success', 'Shop settings updated successfully!');
    }

    public function addCurrency(Request $request)
    {
        if ($request->isMethod('get')) {
            return redirect()->route('settings.index');
        }

        $request->validate([
            'code' => 'required|string|max:10',
            'symbol' => 'required|string|max:10',
            'exchange_rate' => 'required|numeric|min:0.0001',
        ]);

        $code = strtoupper($request->code);

        // Check if currency already exists for this tenant
        if (Currency::where('code', $code)->exists()) {
            return back()->withErrors(['code' => 'This currency code is already registered.'])->withInput();
        }

        Currency::create([
            'code' => $code,
            'symbol' => $request->symbol,
            'exchange_rate' => $request->exchange_rate,
            'is_base' => false,
        ]);

        return redirect()->route('settings.index')->with('success', 'Currency ' . $code . ' added successfully.');
    }

    public function deleteCurrency(Currency $currency)
    {
        if ($currency->is_base) {
            return back()->withErrors(['error' => 'The base currency cannot be deleted.']);
        }

        $currency->delete();
        return redirect()->route('settings.index')->with('success', 'Currency deleted.');
    }

    public function setBaseCurrency(Request $request)
    {
        abort(403, 'Store country and base currency are locked at registration and cannot be changed in settings.');
    }

    public function updateCurrency(Request $request, Currency $currency)
    {
        if ($currency->tenant_id !== auth()->user()->tenant_id) {
            abort(403);
        }

        if ($currency->is_base) {
            abort(403, 'Store base currency is locked at registration and cannot be modified.');
        }

        if ($request->isMethod('get')) {
            return redirect()->route('settings.index');
        }

        $request->validate([
            'code' => 'required|string|max:10',
            'symbol' => 'required|string|max:10',
            'exchange_rate' => 'required|numeric|min:0.0001',
        ]);

        $code = strtoupper(trim($request->code));

        $currency->update([
            'code' => $code,
            'symbol' => trim($request->symbol),
            'exchange_rate' => (float) $request->exchange_rate,
        ]);

        return redirect()->route('settings.index')->with('success', "Currency {$code} updated successfully.");
    }

    /**
     * Switch the active display currency for the current session.
     * Stores the currency ID in the session so all views pick it up instantly.
     */
    public function switchCurrency(Request $request)
    {
        if ($request->isMethod('get') && !$request->has('currency_id')) {
            return redirect()->back();
        }

        $request->validate([
            'currency_id' => 'required|exists:currencies,id',
        ]);

        $tenantId = auth()->user()->tenant_id;
        $currency = Currency::where('id', $request->currency_id)
            ->where('tenant_id', $tenantId)
            ->firstOrFail();

        session(['active_currency_id' => $currency->id]);

        return redirect()->back()->with('success', 'Display currency switched to ' . $currency->code . ' (' . $currency->symbol . ')');
    }

    /**
     * Clients cannot self-switch packages; submit a package change prompt to the SaaS Superadmin.
     */
    public function switchBusinessMode(Request $request)
    {
        $request->validate([
            'plan_id' => 'required|exists:subscription_plans,id',
        ]);

        $tenant = auth()->user()->tenant;
        $plan = SubscriptionPlan::where('is_active', true)->findOrFail($request->plan_id);
        $currentName = $tenant->plan?->name ?? ucfirst((string) ($tenant->business_type ?? 'retail'));

        if ((int) $tenant->current_plan_id === (int) $plan->id) {
            return redirect()->route('settings.index')
                ->with('success', "You are already on {$plan->name}.");
        }

        \App\Models\SupportTicket::create([
            'tenant_id' => $tenant->id,
            'user_id' => auth()->id(),
            'subject' => "Package Change Request: {$currentName} -> {$plan->name}",
            'message' => "Client {$tenant->name} requested to change package from {$currentName} to {$plan->name} ({$plan->business_type}, UGX " . number_format((float) $plan->price_ugx, 0) . "/mo). SaaS Superadmin approval required.",
            'status' => 'open',
            'priority' => 'high',
        ]);

        return redirect()->route('settings.index')
            ->with('success', "Package change request for {$plan->name} sent to SaaS Admin. Your current package remains locked until approved.");
    }

    public function updateRolePermissions(Request $request)
    {
        $tenant = auth()->user()->tenant;

        $data = $request->validate([
            'manager_view_financial_statements' => 'nullable|boolean',
            'manager_view_payroll' => 'nullable|boolean',
            'manager_manage_users' => 'nullable|boolean',
            'manager_manage_inventory' => 'nullable|boolean',
            'manager_delete_sales_expenses' => 'nullable|boolean',
            'manager_view_operational_reports' => 'nullable|boolean',
            'cashier_edit_paid_receipts' => 'nullable|boolean',
            'cashier_apply_discounts' => 'nullable|boolean',
            'cashier_max_discount_pct' => 'nullable|numeric|min:0|max:100',
        ]);

        $tenant->update([
            'role_permissions' => [
                'manager' => [
                    'view_financial_statements' => $request->boolean('manager_view_financial_statements'),
                    'view_payroll' => $request->boolean('manager_view_payroll'),
                    'manage_users' => $request->boolean('manager_manage_users'),
                    'manage_inventory' => $request->boolean('manager_manage_inventory'),
                    'delete_sales_expenses' => $request->boolean('manager_delete_sales_expenses'),
                    'view_operational_reports' => $request->boolean('manager_view_operational_reports'),
                ],
                'cashier' => [
                    'edit_paid_receipts' => $request->boolean('cashier_edit_paid_receipts'),
                    'apply_discounts' => $request->boolean('cashier_apply_discounts'),
                    'max_discount_pct' => round((float) ($data['cashier_max_discount_pct'] ?? 0), 2),
                ],
            ],
        ]);

        return redirect()->route('settings.index')->with('success', 'Role permissions updated.');
    }

    public function updateMobileAppConfig(Request $request)
    {
        $tenant = auth()->user()->tenant;

        $keys = array_keys(Tenant::DEFAULT_MOBILE_APP_CONFIG);
        $config = [];
        foreach ($keys as $key) {
            $config[$key] = $request->boolean($key);
        }

        $tenant->update([
            'mobile_app_config' => $config,
        ]);

        return redirect()->route('settings.index')->with('success', 'Mobile app view visibility settings updated.');
    }
}
