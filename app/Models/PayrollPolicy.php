<?php

namespace App\Models;

use App\Traits\HasTenant;
use Illuminate\Database\Eloquent\Model;

class PayrollPolicy extends Model
{
    use HasTenant;

    protected $fillable = [
        'tenant_id',
        'pay_schedule',
        'currency_code',
        'overtime_multiplier',
        'standard_monthly_hours',
        'late_penalty_amount',
        'tax_rate_percent',
        'tax_exempt_threshold',
        'social_security_employee_percent',
        'social_security_employer_percent',
        'anomaly_spike_percent',
        'default_payment_method',
    ];

    protected $casts = [
        'overtime_multiplier' => 'float',
        'standard_monthly_hours' => 'float',
        'late_penalty_amount' => 'float',
        'tax_rate_percent' => 'float',
        'tax_exempt_threshold' => 'float',
        'social_security_employee_percent' => 'float',
        'social_security_employer_percent' => 'float',
        'anomaly_spike_percent' => 'float',
    ];

    public static function forTenant(int $tenantId): self
    {
        $baseCurrency = Currency::where('tenant_id', $tenantId)->where('is_base', true)->first();

        $policy = static::withoutGlobalScopes()->firstOrCreate(
            ['tenant_id' => $tenantId],
            ['currency_code' => $baseCurrency?->code ?? 'UGX']
        );

        if ($policy->wasRecentlyCreated) {
            $policy->refresh();
        }

        return $policy;
    }

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }
}
