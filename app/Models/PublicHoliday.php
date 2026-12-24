<?php

namespace App\Models;

use App\Traits\HasTenant;
use Illuminate\Database\Eloquent\Model;

class PublicHoliday extends Model
{
    use HasTenant;

    protected $fillable = [
        'tenant_id',
        'name',
        'holiday_date',
        'overtime_multiplier',
        'notes',
    ];

    protected $casts = [
        'holiday_date' => 'date',
        'overtime_multiplier' => 'decimal:2',
    ];
}
