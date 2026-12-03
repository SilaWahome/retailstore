<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FingerprintTemplate extends Model
{
    protected $fillable = [
        'tenant_id',
        'branch_id',
        'user_id',
        'person_name',
        'template_base64',
        'hash_sha256',
        'image_path',
        'is_revoked',
        'allow_system_login',
        'revoked_at',
        'revoked_by',
        'enrolled_by',
    ];

    protected $casts = [
        'is_revoked' => 'boolean',
        'allow_system_login' => 'boolean',
        'revoked_at' => 'datetime',
    ];

    protected $hidden = [
        'template_base64',
    ];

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

    public function enrolledBy()
    {
        return $this->belongsTo(User::class, 'enrolled_by');
    }

    public function revokedBy()
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }
}
