<?php

namespace App\Models;

use App\Traits\HasTenant;
use Illuminate\Database\Eloquent\Model;

class CancellationPolicy extends Model
{
    use HasTenant;

    protected $fillable = ['tenant_id', 'name', 'deadline_hrs', 'penalty_pct'];

    protected $casts = [
        'deadline_hrs' => 'integer',
        'penalty_pct' => 'decimal:2',
    ];
}
