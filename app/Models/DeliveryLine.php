<?php

namespace App\Models;

use App\Traits\HasTenant;
use Illuminate\Database\Eloquent\Model;

class DeliveryLine extends Model
{
    use HasTenant;

    protected $fillable = ['tenant_id', 'delivery_id', 'ingredient_id', 'qty', 'temp_c', 'use_by', 'accepted'];

    protected $casts = [
        'qty' => 'decimal:3',
        'temp_c' => 'decimal:1',
        'use_by' => 'date',
        'accepted' => 'boolean',
    ];

    public function delivery()
    {
        return $this->belongsTo(Delivery::class);
    }

    public function ingredient()
    {
        return $this->belongsTo(Ingredient::class);
    }
}
