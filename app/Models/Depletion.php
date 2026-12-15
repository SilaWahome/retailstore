<?php

namespace App\Models;

use App\Traits\HasTenant;
use Illuminate\Database\Eloquent\Model;

class Depletion extends Model
{
    use HasTenant;

    protected $fillable = [
        'tenant_id',
        'restaurant_order_id',
        'restaurant_order_item_id',
        'menu_item_id',
        'ingredient_id',
        'qty',
        'depleted_at',
    ];

    protected $casts = [
        'qty' => 'decimal:3',
        'depleted_at' => 'datetime',
    ];

    public function ingredient()
    {
        return $this->belongsTo(Ingredient::class);
    }

    public function menuItem()
    {
        return $this->belongsTo(MenuItem::class);
    }

    public function order()
    {
        return $this->belongsTo(RestaurantOrder::class, 'restaurant_order_id');
    }
}
