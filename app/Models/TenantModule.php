<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TenantModule extends Model
{
    protected $fillable = ['tenant_id', 'module_key', 'price_usd', 'is_enabled'];

    protected $casts = [
        'price_usd' => 'decimal:2',
        'is_enabled' => 'boolean',
    ];

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }
}
