<?php

namespace App\Models;

use App\Traits\HasTenant;
use Illuminate\Database\Eloquent\Model;

class EmployeePayrollProfile extends Model
{
    use HasTenant;

    protected $fillable = [
        'tenant_id',
        'user_id',
        'branch_id',
        'pay_type',
        'base_salary',
        'hourly_rate',
        'commission_rate_percent',
        'payment_method',
        'bank_name',
        'bank_account_number',
        'mobile_money_provider',
        'mobile_money_number',
        'tax_id',
        'annual_leave_days',
        'leave_balance_days',
        'default_pretax_deduction',
        'default_posttax_deduction',
        'is_active',
    ];

    protected $casts = [
        'base_salary' => 'float',
        'hourly_rate' => 'float',
        'commission_rate_percent' => 'float',
        'annual_leave_days' => 'float',
        'leave_balance_days' => 'float',
        'default_pretax_deduction' => 'float',
        'default_posttax_deduction' => 'float',
        'is_active' => 'boolean',
    ];

    public function paymentDestinationLabel(): ?string
    {
        if ($this->payment_method === 'mobile_money') {
            $parts = array_filter([$this->mobile_money_provider, $this->mobile_money_number]);
            return $parts ? implode(' — ', $parts) : null;
        }

        if ($this->payment_method === 'bank_transfer') {
            $parts = array_filter([$this->bank_name, $this->bank_account_number]);
            return $parts ? implode(' — ', $parts) : null;
        }

        return ucfirst(str_replace('_', ' ', (string) $this->payment_method));
    }

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }
}
