<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Tenant extends Model
{
    protected $fillable = [
        'name',
        'business_name',
        'logo',
        'brand_color',
        'brand_secondary_color',
        'phone',
        'location',
        'country_code',
        'business_type',
        'current_plan_id',
        'monthly_fee_ugx',
        'monthly_fee_usd',
        'selected_modules',
        'billing_cycle',
        'pending_bill_ugx',
        'tax_rate',
        'min_commission_sales',
        'opening_time',
        'closing_time',
        'off_day',
        'role_permissions',
        'mobile_app_config',
        'subscription_status',
        'subscription_package',
        'subscription_ends_at',
    ];

    protected $casts = [
        'monthly_fee_ugx' => 'decimal:2',
        'monthly_fee_usd' => 'decimal:2',
        'selected_modules' => 'array',
        'pending_bill_ugx' => 'decimal:2',
        'min_commission_sales' => 'decimal:2',
        'role_permissions' => 'array',
        'mobile_app_config' => 'array',
    ];

    public const DEFAULT_MIN_COMMISSION_SALES = 300000.00;

    public function effectiveMinCommissionSales(): float
    {
        return $this->min_commission_sales !== null
            ? max(0.0, (float) $this->min_commission_sales)
            : self::DEFAULT_MIN_COMMISSION_SALES;
    }

    public const DEFAULT_MOBILE_APP_CONFIG = [
        'owner_show_daily_sales' => true,
        'owner_show_monthly_sales' => true,
        'owner_show_expenses' => true,
        'owner_show_balance_sheet' => true,
        'owner_show_staff_clockins' => true,
        'owner_show_staff_tickets' => true,
        'owner_show_login_scans' => true,
        'staff_show_tickets' => true,
        'staff_show_attendance_logs' => true,
    ];

    public function mobileAppConfig(): array
    {
        $saved = is_array($this->mobile_app_config) ? $this->mobile_app_config : [];
        return array_merge(self::DEFAULT_MOBILE_APP_CONFIG, $saved);
    }

    public const DEFAULT_ROLE_PERMISSIONS = [
        'manager' => [
            'view_financial_statements' => false,
            'view_payroll' => false,
            'manage_users' => true,
            'manage_inventory' => true,
            'delete_sales_expenses' => false,
            'view_operational_reports' => true,
        ],
        'cashier' => [
            'edit_paid_receipts' => false,
            'apply_discounts' => false,
            'max_discount_pct' => 0,
        ],
    ];

    public function rolePermissions(): array
    {
        $saved = is_array($this->role_permissions) ? $this->role_permissions : [];

        return [
            'manager' => array_merge(self::DEFAULT_ROLE_PERMISSIONS['manager'], $saved['manager'] ?? []),
            'cashier' => array_merge(self::DEFAULT_ROLE_PERMISSIONS['cashier'], $saved['cashier'] ?? []),
        ];
    }

    public function roleCan(string $role, string $permission): bool
    {
        if (in_array($role, ['admin', 'superadmin'], true)) {
            return true;
        }

        $perms = $this->rolePermissions();
        return (bool) ($perms[$role][$permission] ?? false);
    }

    public function maxCashierDiscountPct(): float
    {
        $perms = $this->rolePermissions();
        if (!($perms['cashier']['apply_discounts'] ?? false)) {
            return 0.0;
        }

        return max(0.0, min(100.0, (float) ($perms['cashier']['max_discount_pct'] ?? 0)));
    }

    public function effectiveOpeningTime(): string
    {
        $val = trim((string) ($this->opening_time ?? ''));
        return $val !== '' ? substr($val, 0, 5) : (string) config('attendance.office_open', '07:00');
    }

    public function effectiveClosingTime(): string
    {
        $val = trim((string) ($this->closing_time ?? ''));
        return $val !== '' ? substr($val, 0, 5) : (string) config('attendance.office_close', '21:00');
    }

    public function offDayLabel(): string
    {
        $day = trim((string) ($this->off_day ?? ''));
        return $day !== '' ? ucfirst(strtolower($day)) : 'None';
    }

    public function effectiveMonthlyFeeUgx(): float
    {
        $customFee = (float) ($this->monthly_fee_ugx ?? 0);
        if ($customFee > 0) {
            return $customFee;
        }

        $usdFee = (float) ($this->monthly_fee_usd ?? 0);
        if ($usdFee > 0) {
            return round($usdFee * SaasSetting::usdExchangeRateUgx(), 2);
        }

        $planPrice = (float) ($this->plan?->price_ugx ?? 0);
        return $planPrice > 0 ? $planPrice : 20000.0;
    }

    public function effectiveMonthlyFeeUsd(): float
    {
        $usdFee = (float) ($this->monthly_fee_usd ?? 0);
        if ($usdFee > 0) {
            return $usdFee;
        }

        return round($this->effectiveMonthlyFeeUgx() / SaasSetting::usdExchangeRateUgx(), 2);
    }

    public function pendingBillAmountUgx(): float
    {
        $explicitPending = (float) ($this->pending_bill_ugx ?? 0);
        if ($explicitPending > 0) {
            return $explicitPending;
        }

        $isExpiredOrSuspended = !in_array($this->subscription_status, ['active', 'trial'])
            || ($this->subscription_ends_at && \Carbon\Carbon::parse($this->subscription_ends_at)->isPast());

        $isDueSoon = $this->subscription_ends_at
            && \Carbon\Carbon::parse($this->subscription_ends_at)->lte(now()->addDays(5));

        if ($isExpiredOrSuspended || $isDueSoon) {
            return $this->effectiveMonthlyFeeUgx();
        }

        return 0.0;
    }

    public function isBillDueOrPromptable(): bool
    {
        return $this->pendingBillAmountUgx() > 0;
    }

    public function plan()
    {
        return $this->belongsTo(SubscriptionPlan::class, 'current_plan_id');
    }

    public function tenantModules()
    {
        return $this->hasMany(TenantModule::class);
    }

    public function canAccess(string $featureKey): bool
    {
        $enabledModules = $this->tenantModules()
            ->where('is_enabled', true)
            ->pluck('module_key')
            ->all();

        if (!empty($enabledModules)) {
            return in_array($featureKey, \App\Support\SaasModules::featuresForModules($enabledModules), true);
        }

        if (is_array($this->selected_modules) && !empty($this->selected_modules)) {
            return in_array($featureKey, \App\Support\SaasModules::featuresForModules($this->selected_modules), true);
        }

        if (!$this->current_plan_id) {
            return false;
        }

        return $this->plan()
            ->whereHas('features', fn ($q) => $q->where('feature_key', $featureKey))
            ->exists();
    }

    public function isRestaurantOrHotel(): bool
    {
        return in_array($this->business_type, ['restaurant', 'hotel']);
    }

    public function isHotel(): bool
    {
        return $this->business_type === 'hotel';
    }

    public function countryCode(): string
    {
        return strtoupper((string) ($this->country_code ?: 'UG'));
    }

    public function countryConfig(): array
    {
        return \App\Support\PayrollJurisdiction::get($this->countryCode());
    }

    public function roomLimit(): ?int
    {
        return $this->plan?->room_limit;
    }

    public function featureKeys(): array
    {
        if (!$this->plan) {
            return [];
        }

        return $this->plan->features()->pluck('feature_key')->all();
    }

    public function branches()
    {
        return $this->hasMany(Branch::class);
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    public function currencies()
    {
        return $this->hasMany(Currency::class);
    }

    public function sales()
    {
        return $this->hasMany(Sale::class);
    }

    public function purchaseOrders()
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function quotations()
    {
        return $this->hasMany(Quotation::class);
    }

    public function expenses()
    {
        return $this->hasMany(Expense::class);
    }

    public function supportTickets()
    {
        return $this->hasMany(SupportTicket::class);
    }
}
