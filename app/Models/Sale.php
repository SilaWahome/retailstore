<?php

namespace App\Models;

use App\Traits\HasTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Sale extends Model
{
    use HasTenant, SoftDeletes;

    protected $fillable = [
        'receipt_number',
        'tenant_id',
        'branch_id',
        'user_id',
        'served_by_user_id',
        'served_by_name',
        'customer_name',
        'customer_phone',
        'order_type',
        'subtotal',
        'discount',
        'tax',
        'total',
        'currency_code',
        'exchange_rate',
        'amount_paid',
        'change_amount',
        'payment_method',
        'mobile_money_provider',
        'payment_reference',
        'payment_status',
        'deletion_reason',
        'deleted_by',
    ];

    protected $casts = [
        'subtotal' => 'decimal:2',
        'discount' => 'decimal:2',
        'tax' => 'decimal:2',
        'total' => 'decimal:2',
        'exchange_rate' => 'decimal:4',
        'amount_paid' => 'decimal:2',
        'change_amount' => 'decimal:2',
        'deleted_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::created(function (Sale $sale) {
            if (empty($sale->receipt_number)) {
                $tenant = $sale->tenant_id ? Tenant::find($sale->tenant_id) : null;
                $at = $sale->created_at ? \Carbon\Carbon::parse($sale->created_at) : now();
                $sale->updateQuietly([
                    'receipt_number' => self::formatReceiptNumber($tenant, (int) $sale->id, $at),
                ]);
            }
        });
    }

    public static function formatReceiptNumber(?Tenant $tenant, int $id, ?\Carbon\Carbon $at = null): string
    {
        $rawName = (string) ($tenant?->business_name ?: ($tenant?->name ?: 'ST'));
        $alpha = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $rawName) ?: 'ST');
        $prefix = substr($alpha, 0, 2);
        $date = $at ?? now();
        $month = $date->format('m');
        $weekOfMonth = (string) $date->weekOfMonth;
        $day = $date->format('d');
        $seq = str_pad((string) $id, 4, '0', STR_PAD_LEFT);

        return "{$prefix}-{$month}{$weekOfMonth}{$day}-{$seq}";
    }

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function servedByUser()
    {
        return $this->belongsTo(User::class, 'served_by_user_id');
    }

    public function effectiveServerName(): string
    {
        $servedBy = trim((string) $this->served_by_name);
        if ($servedBy !== '') {
            return $servedBy;
        }

        return $this->servedByUser?->name ?? $this->user?->name ?? 'System';
    }

    public function deletedByUser()
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function items()
    {
        return $this->hasMany(SaleItem::class);
    }
}

