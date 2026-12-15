<?php

namespace App\Models;

use App\Traits\HasTenant;
use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    use HasTenant;

    protected $fillable = ['tenant_id', 'name', 'lead_time_hrs', 'phone', 'email'];

    protected $casts = ['lead_time_hrs' => 'integer'];

    public function ingredients()
    {
        return $this->hasMany(Ingredient::class);
    }
}
