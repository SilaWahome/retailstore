<?php

namespace App\Models;

use App\Traits\HasTenant;
use Illuminate\Database\Eloquent\Model;

class Booking extends Model
{
    use HasTenant;

    protected $fillable = [
        'tenant_id',
        'room_id',
        'room_type_id',
        'rate_plan_id',
        'guest_name',
        'guest_phone',
        'guest_id_number',
        'check_in_date',
        'check_out_date',
        'nightly_rate_ugx',
        'status',
        'guarantee',
        'channel',
        'notes',
        'checked_in_at',
        'checked_out_at',
    ];

    protected $casts = [
        'check_in_date' => 'date',
        'check_out_date' => 'date',
        'nightly_rate_ugx' => 'decimal:2',
        'checked_in_at' => 'datetime',
        'checked_out_at' => 'datetime',
    ];

    public function room()
    {
        return $this->belongsTo(Room::class, 'room_id');
    }

    public function roomType()
    {
        return $this->belongsTo(RoomType::class, 'room_type_id');
    }

    public function ratePlan()
    {
        return $this->belongsTo(RatePlan::class, 'rate_plan_id');
    }

    public function nights()
    {
        return $this->hasMany(ReservationNight::class, 'booking_id');
    }

    public function walkLog()
    {
        return $this->hasOne(WalkLog::class, 'booking_id');
    }

    public function folio()
    {
        return $this->hasOne(GuestFolio::class, 'booking_id');
    }
}

