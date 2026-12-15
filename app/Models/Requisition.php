<?php

namespace App\Models;

use App\Traits\HasTenant;
use Illuminate\Database\Eloquent\Model;

class Requisition extends Model
{
    use HasTenant;

    protected $fillable = ['tenant_id', 'outlet', 'issued_by', 'issued_at', 'notes'];

    protected $casts = ['issued_at' => 'datetime'];

    public function lines()
    {
        return $this->hasMany(RequisitionLine::class);
    }
}
