<?php

namespace App\Models;

use App\Traits\HasTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class NonSellableItem extends Model
{
    use HasFactory, HasTenant;

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'name',
        'category',
        'item_code',
        'unit',
        'quantity',
        'minimum_stock',
        'unit_cost',
        'condition_status',
        'location_note',
        'notes',
        'is_active',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'minimum_stock' => 'integer',
        'unit_cost' => 'float',
        'is_active' => 'boolean',
    ];

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function logs()
    {
        return $this->hasMany(NonSellableInventoryLog::class)->orderByDesc('created_at');
    }

    public function isLowStock(): bool
    {
        return $this->quantity <= $this->minimum_stock;
    }
}
