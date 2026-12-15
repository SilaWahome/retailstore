<?php

namespace App\Models;

use App\Traits\HasTenant;
use Illuminate\Database\Eloquent\Model;

class PhysicalCount extends Model
{
    use HasTenant;

    protected $fillable = ['tenant_id', 'counted_at', 'counted_by', 'notes'];

    protected $casts = ['counted_at' => 'datetime'];

    public function lines()
    {
        return $this->hasMany(PhysicalCountLine::class);
    }
}
