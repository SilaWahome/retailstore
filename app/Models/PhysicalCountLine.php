<?php

namespace App\Models;

use App\Traits\HasTenant;
use Illuminate\Database\Eloquent\Model;

class PhysicalCountLine extends Model
{
    use HasTenant;

    protected $fillable = ['tenant_id', 'physical_count_id', 'ingredient_id', 'qty'];

    protected $casts = ['qty' => 'decimal:3'];

    public function physicalCount()
    {
        return $this->belongsTo(PhysicalCount::class);
    }

    public function ingredient()
    {
        return $this->belongsTo(Ingredient::class);
    }
}
