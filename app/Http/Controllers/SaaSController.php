<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SupportTicket;
use App\Models\IoTecTransaction;
use App\Models\SaasSetting;
use App\Models\SubscriptionPlan;
use App\Models\TenantModule;
use App\Support\SaasModules;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Carbon\Carbon;

class SaaSController extends Controller
{
    public function index()
    {
        // 1. SaaS Aggregate Analytics (All Tenants)
        $totalTenants = Tenant::count();
        $totalAdmins = User::where('role', 'admin')->count();
        $totalProducts = Product::withoutGlobalScopes()->count();
        $totalAssetsUgx = (float) (Product::withoutGlobalScopes()
            ->selectRaw('SUM(quantity * cost) as total_val')
            ->value('total_val') ?? 0);
        $grossSales = Sale::withoutGlobalScopes()->sum('total');

        // 2. Tenants detailed overview with aggregates
        $tenantsList = Tenant::with(['tenantModules', 'plan'])
            ->withCount(['users', 'products', 'sales'])
            ->get()
            ->map(function ($tenant) {
                $tenant->total_sales_amount = Sale::withoutGlobalScopes()->where('tenant_id', $tenant->id)->sum('total');
                $enabled = $tenant->tenantModules->where('is_enabled', true)->pluck('module_key')->values()->all();
                if (empty($enabled) && is_array($tenant->selected_modules) && !empty($tenant->selected_modules)) {
                    $enabled = $tenant->selected_modules;
                }
                if (empty($enabled)) {
                    $enabled = $tenant->business_type === 'hotel'
                        ? ['core_pos', 'restaurant', 'hotel']
                        : ($tenant->business_type === 'restaurant' ? ['core_pos', 'restaurant'] : ['core_pos']);
                }
                $tenant->active_modules = $enabled;
                return $tenant;
            });

        // 3. All Admin Users list
        $adminsList = User::where('role', 'admin')
            ->with('tenant')
            ->orderBy('created_at', 'desc')
            ->get();

        // 4. Support tickets submitted by clients
        $ticketsList = SupportTicket::with(['tenant', 'user'])
            ->orderBy('created_at', 'desc')
            ->get();

        // 5. Chart Metrics
        $packageDistribution = Tenant::selectRaw('subscription_package, count(*) as count')
            ->groupBy('subscription_package')
            ->get();

        $ticketStatusDistribution = SupportTicket::selectRaw('status, count(*) as count')
            ->groupBy('status')
            ->get();

        // 6. Soft Deleted Sales Audit Log (Validity: 1 Year)
        $softDeletedSales = Sale::onlyTrashed()
            ->withoutGlobalScopes()
            ->with(['tenant', 'branch', 'user', 'deletedByUser', 'items.product'])
            ->orderBy('deleted_at', 'desc')
            ->paginate(15, ['*'], 'deleted_page');

        $totalDeletedSalesCount = Sale::onlyTrashed()->withoutGlobalScopes()->count();
        $totalDeletedSalesAmount = Sale::onlyTrashed()->withoutGlobalScopes()->sum('total');

        // 7. ioTec Mobile Money Metrics (UGX)
        $totalIotecCollections = (float) IoTecTransaction::where('type', 'collection')
            ->where('status', 'complete')
            ->sum('amount');

        $totalIotecSaasFees = (float) IoTecTransaction::where('type', 'disbursement')
            ->where('status', 'complete')
            ->sum('fee');

        $totalIotecDisbursements = (float) IoTecTransaction::where('type', 'disbursement')
            ->where('status', 'complete')
            ->sum('amount');

        $iotecTransactions = IoTecTransaction::with(['tenant', 'user'])
            ->orderBy('created_at', 'desc')
            ->paginate(15, ['*'], 'iotec_page');

        $usdExchangeRate = SaasSetting::usdExchangeRateUgx();
        $annualDiscountPct = SaasSetting::annualDiscountPercent();
        $moduleCatalog = SaasModules::allWithPricing();
        $packageChangePrompts = SupportTicket::with(['tenant', 'user'])
            ->where('status', 'open')
            ->where('subject', 'like', 'Package Change Request:%')
            ->orderByDesc('created_at')
            ->get();

        return view('saas.analytics', compact(
            'usdExchangeRate',
            'annualDiscountPct',
            'moduleCatalog',
            'packageChangePrompts',
            'totalTenants',
            'totalAdmins',
            'totalProducts',
            'totalAssetsUgx',
            'grossSales',
            'tenantsList',
            'adminsList',
            'ticketsList',
            'packageDistribution',
            'ticketStatusDistribution',
            'softDeletedSales',
            'totalDeletedSalesCount',
            'totalDeletedSalesAmount',
            'totalIotecCollections',
            'totalIotecSaasFees',
            'totalIotecDisbursements',
            'iotecTransactions'
        ));
    }

    /**
     * Print receipt for a soft-deleted sale.
     */
    public function printDeletedReceipt($id)
    {
        $sale = Sale::onlyTrashed()
            ->withoutGlobalScopes()
            ->with(['tenant', 'branch', 'user', 'deletedByUser', 'items.product'])
            ->findOrFail($id);

        return view('saas.receipt_deleted', compact('sale'));
    }

    /**
     * Instant 1-Year Subscription Renewal for client.
     */
    public function renewSubscription(Request $request, Tenant $tenant)
    {
        // Standard validity is 1 year
        $baseDate = ($tenant->subscription_ends_at && Carbon::parse($tenant->subscription_ends_at)->isFuture())
            ? Carbon::parse($tenant->subscription_ends_at)
            : now();

        $newEndsAt = $baseDate->copy()->addYear();

        $tenant->update([
            'subscription_status' => 'active',
            'subscription_ends_at' => $newEndsAt,
        ]);

        return redirect()->route('saas')->with('success', "Tenant '{$tenant->name}' renewed instantly! Subscription is ACTIVE until " . $newEndsAt->format('Y-m-d') . ".");
    }

    /**
     * Update subscription package, selectable modules, billing cycle, or custom date.
     */
    public function updateSubscription(Request $request, Tenant $tenant)
    {
        $validModuleKeys = array_keys(SaasModules::catalog());

        $request->validate([
            'modules' => 'nullable|array|min:1',
            'modules.*' => ['string', Rule::in($validModuleKeys)],
            'billing_cycle' => 'nullable|in:monthly,annual',
            'subscription_package' => 'nullable|string|max:50',
            'subscription_ends_at' => 'required|date',
            'monthly_fee_ugx' => 'nullable|numeric|min:0',
            'pending_bill_ugx' => 'nullable|numeric|min:0',
        ]);

        $endsAt = Carbon::parse($request->subscription_ends_at);
        $status = $endsAt->isFuture() ? 'active' : 'expired';
        $billingCycle = $request->input('billing_cycle', $tenant->billing_cycle ?: 'monthly') === 'annual' ? 'annual' : 'monthly';

        $updates = [
            'subscription_ends_at' => $request->subscription_ends_at,
            'subscription_status' => $status,
            'billing_cycle' => $billingCycle,
        ];

        if ($request->has('modules') && is_array($request->modules) && count($request->modules) > 0) {
            $selectedModules = array_values(array_unique($request->modules));
            $modulePrices = SaasSetting::modulePricesUsd();
            $rate = SaasSetting::usdExchangeRateUgx();
            $discountPct = SaasSetting::annualDiscountPercent();

            $totalUsd = 0.0;
            foreach ($selectedModules as $modKey) {
                $totalUsd += (float) ($modulePrices[$modKey] ?? 0.0);
            }
            $totalUsd = round($totalUsd, 2);
            $monthlyUgx = round($totalUsd * $rate, 2);
            $amountToPayUgx = $billingCycle === 'annual'
                ? round(($totalUsd * 12) * (1 - ($discountPct / 100)) * $rate, 2)
                : $monthlyUgx;

            if (in_array('hotel', $selectedModules, true)) {
                $businessType = 'hotel';
                $plan = SubscriptionPlan::where('slug', 'hotel-pro')->first() ?: SubscriptionPlan::where('business_type', 'hotel')->first();
            } elseif (in_array('restaurant', $selectedModules, true)) {
                $businessType = 'restaurant';
                $plan = SubscriptionPlan::where('slug', 'restaurant-only')->first() ?: SubscriptionPlan::where('business_type', 'restaurant')->first();
            } else {
                $businessType = 'retail';
                $plan = SubscriptionPlan::where('slug', 'retail-basic')->first() ?: SubscriptionPlan::where('business_type', 'retail')->first();
            }

            foreach ($validModuleKeys as $modKey) {
                $isEnabled = in_array($modKey, $selectedModules, true);
                TenantModule::updateOrCreate(
                    ['tenant_id' => $tenant->id, 'module_key' => $modKey],
                    [
                        'price_usd' => (float) ($modulePrices[$modKey] ?? 0.0),
                        'is_enabled' => $isEnabled,
                    ]
                );
            }

            $updates['business_type'] = $businessType;
            $updates['current_plan_id'] = $plan?->id ?? $tenant->current_plan_id;
            $updates['selected_modules'] = $selectedModules;
            $updates['monthly_fee_usd'] = $totalUsd;
            $updates['monthly_fee_ugx'] = $request->filled('monthly_fee_ugx') ? (float) $request->monthly_fee_ugx : $monthlyUgx;
            $updates['pending_bill_ugx'] = $request->filled('pending_bill_ugx') ? (float) $request->pending_bill_ugx : $amountToPayUgx;
            $updates['subscription_package'] = $billingCycle === 'annual' ? 'modular-annual' : 'modular';
        } else {
            $updates['subscription_package'] = $request->input('subscription_package', $tenant->subscription_package ?: 'basic');
            $updates['monthly_fee_ugx'] = $request->filled('monthly_fee_ugx') ? (float) $request->monthly_fee_ugx : ($tenant->monthly_fee_ugx ?: 20000);
            $updates['pending_bill_ugx'] = $request->filled('pending_bill_ugx') ? (float) $request->pending_bill_ugx : (float) $tenant->pending_bill_ugx;
        }

        $tenant->update($updates);

        return redirect()->route('saas')->with('success', "Package, modules & billing updated for {$tenant->name}. Status: " . strtoupper($status));
    }

    /**
     * Toggle Tenant status between Active and Suspended.
     */
    public function toggleStatus(Tenant $tenant)
    {
        if ($tenant->subscription_status === 'active') {
            $newStatus = 'suspended';
            $tenant->update(['subscription_status' => $newStatus]);
        } else {
            // Activating an expired or suspended tenant:
            // Ensure subscription_ends_at is valid (defaults to 1 year if expired or missing)
            $endsAt = $tenant->subscription_ends_at;
            if (!$endsAt || Carbon::parse($endsAt)->isPast()) {
                $endsAt = now()->addYear();
            }

            $newStatus = 'active';
            $tenant->update([
                'subscription_status' => 'active',
                'subscription_ends_at' => $endsAt,
            ]);
        }

        return redirect()->route('saas')->with('success', "Tenant '{$tenant->name}' status changed to " . strtoupper($newStatus) . ".");
    }

    public function resolveTicket(SupportTicket $ticket)
    {
        $ticket->update(['status' => 'resolved']);
        return redirect()->route('saas')->with('success', "Support ticket #{$ticket->id} resolved.");
    }

    public function impersonate(Tenant $tenant)
    {
        $superadminId = auth()->id();

        // Find tenant admin user or staff user
        $tenantUser = User::where('tenant_id', $tenant->id)
            ->where('role', 'admin')
            ->first();

        if (!$tenantUser) {
            $tenantUser = User::where('tenant_id', $tenant->id)->first();
        }

        if (!$tenantUser) {
            return back()->withErrors(['error' => "No user accounts registered for {$tenant->name}."]);
        }

        // Store impersonation metadata in session
        session([
            'impersonating_from_saas' => true,
            'original_superadmin_id' => $superadminId,
            'impersonated_tenant_name' => $tenant->name,
        ]);

        \Illuminate\Support\Facades\Auth::login($tenantUser);

        return redirect('/')->with('success', "Logged in as {$tenantUser->name} ({$tenant->name}).");
    }

    public function stopImpersonation()
    {
        $originalSuperadminId = session('original_superadmin_id');

        if ($originalSuperadminId) {
            $superadmin = User::withoutGlobalScopes()->find($originalSuperadminId);
            if ($superadmin && $superadmin->role === 'superadmin') {
                \Illuminate\Support\Facades\Auth::login($superadmin);
            }
        }

        session()->forget(['tenant_id', 'impersonating_from_saas', 'original_superadmin_id', 'impersonated_tenant_name']);

        return redirect()->route('saas')->with('success', 'Returned to SaaS Superadmin Dashboard.');
    }

    public function updatePricingSettings(Request $request)
    {
        $data = $request->validate([
            'usd_exchange_rate_ugx' => 'required|numeric|min:100|max:1000000',
            'annual_discount_percent' => 'nullable|numeric|min:0|max:80',
            'module_prices' => 'required|array',
            'module_prices.*' => 'required|numeric|min:0|max:10000',
        ]);

        SaasSetting::setValue('usd_exchange_rate_ugx', (string) round((float) $data['usd_exchange_rate_ugx'], 2));
        if (array_key_exists('annual_discount_percent', $data) && $data['annual_discount_percent'] !== null) {
            SaasSetting::setValue('annual_discount_percent', (string) round((float) $data['annual_discount_percent'], 1));
        }

        $cleanPrices = [];
        foreach (array_keys(SaasModules::catalog()) as $modKey) {
            $cleanPrices[$modKey] = round((float) ($data['module_prices'][$modKey] ?? 0), 2);
        }
        SaasSetting::setValue('module_prices_usd', json_encode($cleanPrices));

        return redirect()->route('saas')->with('success', 'USD module prices and exchange rate updated.');
    }
}
