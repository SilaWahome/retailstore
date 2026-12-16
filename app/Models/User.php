<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

use App\Traits\HasTenant;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, HasTenant;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'branch_id',
        'name',
        'email',
        'password',
        'role',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'mobile_api_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'onboarding_completed_at' => 'datetime',
        ];
    }

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Collect unique staff and enrolled floor-server names for "Served By" selection.
     *
     * @return list<string>
     */
    public static function tenantServerNames(?int $tenantId): array
    {
        if (!$tenantId) {
            return [];
        }

        $userNames = self::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('role', '!=', 'superadmin')
            ->pluck('name');

        $fingerprintNames = FingerprintTemplate::where('tenant_id', $tenantId)
            ->where('is_revoked', false)
            ->pluck('person_name');

        $seen = [];
        foreach ($userNames->merge($fingerprintNames) as $raw) {
            $trimmed = trim((string) $raw);
            if ($trimmed === '') {
                continue;
            }
            $key = mb_strtolower($trimmed);
            if (!isset($seen[$key])) {
                $seen[$key] = $trimmed;
            }
        }

        $names = array_values($seen);
        natcasesort($names);

        return array_values($names);
    }
}
