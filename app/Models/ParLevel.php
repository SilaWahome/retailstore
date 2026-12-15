<?php

namespace App\Models;

use App\Traits\HasTenant;
use Illuminate\Database\Eloquent\Model;

class ParLevel extends Model
{
    use HasTenant;

    protected $fillable = ['tenant_id', 'ingredient_id', 'outlet', 'qty', 'safety_pct'];

    protected $casts = [
        'qty' => 'decimal:3',
        'safety_pct' => 'decimal:2',
    ];

    public function ingredient()
    {
        return $this->belongsTo(Ingredient::class);
    }
}
