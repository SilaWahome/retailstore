<?php

namespace App\Models;

use App\Traits\HasTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class NonSellableInventoryLog extends Model
{
    use HasFactory, HasTenant;

    protected $fillable = [
        'tenant_id',
        'non_sellable_item_id',
        'user_id',
        'action',
        'quantity_change',
        'quantity_after',
        'notes',
    ];

    protected $casts = [
        'quantity_change' => 'integer',
        'quantity_after' => 'integer',
    ];

    public function item()
    {
        return $this->belongsTo(NonSellableItem::class, 'non_sellable_item_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
