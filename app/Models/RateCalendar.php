<?php

namespace App\Models;

use App\Traits\HasTenant;
use Illuminate\Database\Eloquent\Model;

class RateCalendar extends Model
{
    use HasTenant;

    protected $table = 'rate_calendar';

    protected $fillable = [
        'tenant_id',
        'room_type_id',
        'stay_date',
        'rate_plan_id',
        'price',
        'min_los',
        'max_los',
        'closed',
    ];

    protected $casts = [
        'stay_date' => 'date',
        'price' => 'decimal:2',
        'min_los' => 'integer',
        'max_los' => 'integer',
        'closed' => 'boolean',
    ];

    public function roomType()
    {
        return $this->belongsTo(RoomType::class);
    }

    public function ratePlan()
    {
        return $this->belongsTo(RatePlan::class);
    }
}
