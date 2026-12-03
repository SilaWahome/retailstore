<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PayrollJournalEntry extends Model
{
    protected $fillable = [
        'tenant_id',
        'payroll_run_id',
        'entry_date',
        'reference',
        'idempotency_key',
        'account_code',
        'account_name',
        'payment_method',
        'debit',
        'credit',
        'memo',
        'created_by',
    ];

    protected $casts = [
        'entry_date' => 'date',
        'debit' => 'float',
        'credit' => 'float',
    ];

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    public function payrollRun()
    {
        return $this->belongsTo(PayrollRun::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
