<?php

namespace App\Models;

use App\Traits\HasTenant;
use Illuminate\Database\Eloquent\Model;

class WalkLog extends Model
{
    use HasTenant;

    protected $fillable = ['tenant_id', 'booking_id', 'relocated_to', 'cost', 'authorised_by', 'notes'];

    protected $casts = ['cost' => 'decimal:2'];

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }
}
