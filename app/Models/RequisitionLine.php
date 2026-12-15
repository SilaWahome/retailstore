<?php

namespace App\Models;

use App\Traits\HasTenant;
use Illuminate\Database\Eloquent\Model;

class RequisitionLine extends Model
{
    use HasTenant;

    protected $fillable = ['tenant_id', 'requisition_id', 'ingredient_id', 'qty'];

    protected $casts = ['qty' => 'decimal:3'];

    public function requisition()
    {
        return $this->belongsTo(Requisition::class);
    }

    public function ingredient()
    {
        return $this->belongsTo(Ingredient::class);
    }
}
