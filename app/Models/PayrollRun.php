<?php

namespace App\Models;

use App\Traits\HasTenant;
use Illuminate\Database\Eloquent\Model;

class PayrollRun extends Model
{
    use HasTenant;

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'country_code',
        'run_number',
        'period_start',
        'period_end',
        'pay_date',
        'pay_schedule',
        'currency_code',
        'status',
        'policy_snapshot',
        'total_gross',
        'total_deductions',
        'total_tax',
        'total_social_security_employee',
        'total_social_security_employer',
        'total_shif',
        'total_housing_levy_employee',
        'total_housing_levy_employer',
        'total_net',
        'journal_posted_at',
        'journal_idempotency_key',
        'created_by',
        'approved_by',
        'approved_at',
        'paid_at',
        'paid_by',
        'statutory_paid_at',
        'payment_reference',
        'notes',
    ];

    protected $casts = [
        'period_start' => 'date',
        'period_end' => 'date',
        'pay_date' => 'date',
        'policy_snapshot' => 'array',
        'total_gross' => 'float',
        'total_deductions' => 'float',
        'total_tax' => 'float',
        'total_social_security_employee' => 'float',
        'total_social_security_employer' => 'float',
        'total_shif' => 'float',
        'total_housing_levy_employee' => 'float',
        'total_housing_levy_employer' => 'float',
        'total_net' => 'float',
        'journal_posted_at' => 'datetime',
        'approved_at' => 'datetime',
        'paid_at' => 'datetime',
        'statutory_paid_at' => 'datetime',
    ];

    public function isLocked(): bool
    {
        return in_array($this->status, ['approved', 'journaled'], true);
    }

    public function isPaid(): bool
    {
        return $this->paid_at !== null;
    }

    public function isStatutoryPaid(): bool
    {
        return $this->statutory_paid_at !== null;
    }

    public function statutoryLiabilityTotal(): float
    {
        return round(
            (float) $this->total_tax
            + (float) $this->total_social_security_employee
            + (float) $this->total_social_security_employer
            + (float) $this->total_shif
            + (float) $this->total_housing_levy_employee
            + (float) $this->total_housing_levy_employer,
            2
        );
    }

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function items()
    {
        return $this->hasMany(PayrollRunItem::class);
    }

    public function journalEntries()
    {
        return $this->hasMany(PayrollJournalEntry::class);
    }

    public function auditLogs()
    {
        return $this->hasMany(PayrollAuditLog::class)->orderByDesc('created_at');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
