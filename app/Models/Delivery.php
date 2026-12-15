<?php

namespace App\Models;

use App\Traits\HasTenant;
use Illuminate\Database\Eloquent\Model;

class Delivery extends Model
{
    use HasTenant;

    protected $fillable = ['tenant_id', 'supplier_id', 'received_at', 'received_by', 'notes'];

    protected $casts = ['received_at' => 'datetime'];

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function lines()
    {
        return $this->hasMany(DeliveryLine::class);
    }
}
