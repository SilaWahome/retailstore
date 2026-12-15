<?php

namespace App\Models;

use App\Traits\HasTenant;
use Illuminate\Database\Eloquent\Model;

class OverbookingBuffer extends Model
{
    use HasTenant;

    protected $fillable = ['tenant_id', 'segment', 'dow', 'buffer_pct'];

    protected $casts = [
        'dow' => 'integer',
        'buffer_pct' => 'decimal:2',
    ];
}
