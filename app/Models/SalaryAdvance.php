<?php

namespace App\Models;

use App\Traits\HasTenant;
use Illuminate\Database\Eloquent\Model;

class SalaryAdvance extends Model
{
    use HasTenant;

    protected $fillable = [
        'tenant_id',
        'user_id',
        'branch_id',
        'amount',
        'advance_date',
        'payment_method',
        'reference',
        'reason',
        'status',
        'payroll_run_id',
        'recovered_at',
        'issued_by',
    ];

    protected $casts = [
        'amount' => 'float',
        'advance_date' => 'date',
        'recovered_at' => 'datetime',
    ];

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

    public function payrollRun()
    {
        return $this->belongsTo(PayrollRun::class);
    }

    public function issuedByUser()
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
