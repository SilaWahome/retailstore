<?php

namespace App\Models;

use App\Traits\HasTenant;
use Illuminate\Database\Eloquent\Model;

class InHouseBatch extends Model
{
    use HasTenant;

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'product_id',
        'ingredient_id',
        'raw_qty_used',
        'produced_qty',
        'unit_cost',
        'notes',
        'produced_by',
        'produced_at',
    ];

    protected $casts = [
        'raw_qty_used' => 'decimal:3',
        'produced_qty' => 'decimal:3',
        'unit_cost' => 'decimal:2',
        'produced_at' => 'datetime',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function ingredient()
    {
        return $this->belongsTo(Ingredient::class);
    }

    public function producer()
    {
        return $this->belongsTo(User::class, 'produced_by');
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }
}
