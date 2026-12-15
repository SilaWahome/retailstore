<?php

namespace App\Models;

use App\Traits\HasTenant;
use Illuminate\Database\Eloquent\Model;

class RevparDailySnapshot extends Model
{
    use HasTenant;

    protected $fillable = [
        'tenant_id',
        'room_type_id',
        'stay_date',
        'allotment',
        'sold',
        'room_revenue',
        'revpar',
        'occupancy_pct',
        'refreshed_at',
    ];

    protected $casts = [
        'stay_date' => 'date',
        'allotment' => 'integer',
        'sold' => 'integer',
        'room_revenue' => 'decimal:2',
        'revpar' => 'decimal:2',
        'occupancy_pct' => 'decimal:2',
        'refreshed_at' => 'datetime',
    ];

    public function roomType()
    {
        return $this->belongsTo(RoomType::class);
    }
}
