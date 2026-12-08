<?php

namespace App\Models;

use App\Traits\HasTenant;
use Illuminate\Database\Eloquent\Model;

class Attendance extends Model
{
    use HasTenant;

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'premise_branch_id',
        'user_id',
        'fingerprint_template_id',
        'date',
        'check_in',
        'check_out',
        'status',
        'clock_in_method',
        'clock_out_method',
        'shift_started_at',
        'premise_verified_at',
        'clock_in_lat',
        'clock_in_lng',
        'clock_in_distance_m',
        'clock_in_within_geofence',
        'clock_out_lat',
        'clock_out_lng',
        'clock_out_distance_m',
        'clock_out_within_geofence',
        'hours_worked',
    ];

    protected $casts = [
        'shift_started_at' => 'datetime',
        'premise_verified_at' => 'datetime',
        'clock_in_within_geofence' => 'boolean',
        'clock_out_within_geofence' => 'boolean',
        'hours_worked' => 'float',
    ];

    public function fingerprintTemplate()
    {
        return $this->belongsTo(FingerprintTemplate::class);
    }

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
