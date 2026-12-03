<?php

namespace App\Models;

use App\Support\PayrollJurisdiction;
use App\Traits\HasTenant;
use Illuminate\Database\Eloquent\Model;

class PayrollPolicy extends Model
{
    use HasTenant;

    protected $fillable = [
        'tenant_id',
        'country_code',
        'pay_schedule',
        'currency_code',
        'tax_calculation_mode',
        'apply_paye',
        'apply_nssf',
        'apply_shif',
        'apply_housing_levy',
        'overtime_multiplier',
        'standard_monthly_hours',
        'late_penalty_amount',
        'tax_rate_percent',
        'tax_exempt_threshold',
        'personal_relief_amount',
        'social_security_employee_percent',
        'social_security_employer_percent',
        'shif_rate_percent',
        'shif_min_amount',
        'housing_levy_percent',
        'nssf_tier1_limit',
        'nssf_tier2_limit',
        'nssf_rate_percent',
        'anomaly_spike_percent',
        'default_payment_method',
    ];

    protected $casts = [
        'apply_paye' => 'boolean',
        'apply_nssf' => 'boolean',
        'apply_shif' => 'boolean',
        'apply_housing_levy' => 'boolean',
        'overtime_multiplier' => 'float',
        'standard_monthly_hours' => 'float',
        'late_penalty_amount' => 'float',
        'tax_rate_percent' => 'float',
        'tax_exempt_threshold' => 'float',
        'personal_relief_amount' => 'float',
        'social_security_employee_percent' => 'float',
        'social_security_employer_percent' => 'float',
        'shif_rate_percent' => 'float',
        'shif_min_amount' => 'float',
        'housing_levy_percent' => 'float',
        'nssf_tier1_limit' => 'float',
        'nssf_tier2_limit' => 'float',
        'nssf_rate_percent' => 'float',
        'anomaly_spike_percent' => 'float',
    ];

    public static function forTenant(int $tenantId): self
    {
        $tenant = Tenant::find($tenantId);
        $baseCurrency = Currency::where('tenant_id', $tenantId)->where('is_base', true)->first();

        $countryCode = $tenant?->country_code
            ?: PayrollJurisdiction::inferFromCurrency($baseCurrency?->code);

        $defaults = PayrollJurisdiction::defaultPolicyValues($countryCode);
        $lockedCurrencyCode = $baseCurrency?->code ? strtoupper($baseCurrency->code) : $defaults['currency_code'];
        $defaults['currency_code'] = $lockedCurrencyCode;

        $policy = static::withoutGlobalScopes()->firstOrCreate(
            ['tenant_id' => $tenantId],
            $defaults
        );

        if ($policy->wasRecentlyCreated) {
            $policy->refresh();
        }

        // Keep country_code & locked base currency_code synced to the tenant
        if (strtoupper((string) $policy->country_code) !== strtoupper($countryCode)
            || strtoupper((string) $policy->currency_code) !== $lockedCurrencyCode) {
            $policy->update([
                'country_code' => strtoupper($countryCode),
                'currency_code' => $lockedCurrencyCode,
            ]);
        }

        return $policy;
    }

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }
}
