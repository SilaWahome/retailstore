<?php

namespace App\Models;

use App\Traits\HasTenant;
use Illuminate\Database\Eloquent\Model;

class RatePlan extends Model
{
    use HasTenant;

    protected $fillable = ['tenant_id', 'room_type_id', 'policy_id', 'name', 'refundable'];

    protected $casts = ['refundable' => 'boolean'];

    public function roomType()
    {
        return $this->belongsTo(RoomType::class);
    }

    public function policy()
    {
        return $this->belongsTo(CancellationPolicy::class, 'policy_id');
    }
}
