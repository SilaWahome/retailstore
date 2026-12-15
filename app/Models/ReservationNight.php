<?php

namespace App\Models;

use App\Traits\HasTenant;
use Illuminate\Database\Eloquent\Model;

class ReservationNight extends Model
{
    use HasTenant;

    protected $fillable = [
        'tenant_id',
        'booking_id',
        'stay_date',
        'room_type_id',
        'rate_plan_id',
        'room_id',
    ];

    protected $casts = [
        'stay_date' => 'date',
    ];

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function roomType()
    {
        return $this->belongsTo(RoomType::class);
    }

    public function ratePlan()
    {
        return $this->belongsTo(RatePlan::class);
    }

    public function room()
    {
        return $this->belongsTo(Room::class);
    }
}
