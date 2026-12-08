<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Branch extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'name',
        'code',
        'address',
        'phone',
        'latitude',
        'longitude',
        'geofence_radius_meters',
        'qr_token',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'latitude' => 'float',
        'longitude' => 'float',
        'geofence_radius_meters' => 'integer',
    ];

    public function ensureQrToken(): string
    {
        if (!$this->qr_token) {
            $this->qr_token = 'BR-' . strtoupper(Str::random(24));
            $this->save();
        }

        return $this->qr_token;
    }

    /**
     * Extract a raw branch QR token from either a JSON QR payload or a plain token string.
     */
    public static function extractQrTokenFromPayload(?string $raw): string
    {
        $trimmed = trim((string) $raw);
        if ($trimmed === '') {
            return '';
        }

        if (str_starts_with($trimmed, '{')) {
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded) && !empty($decoded['qr_token']) && is_string($decoded['qr_token'])) {
                return trim($decoded['qr_token']);
            }
        }

        return $trimmed;
    }

    /**
     * Calculate Haversine distance in meters from the branch's pinned coordinates.
     */
    public function distanceMetersFrom(float $lat, float $lng): ?int
    {
        if ($this->latitude === null || $this->longitude === null) {
            return null;
        }

        $earthRadius = 6371000;
        $dLat = deg2rad($lat - $this->latitude);
        $dLng = deg2rad($lng - $this->longitude);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($this->latitude)) * cos(deg2rad($lat)) * sin($dLng / 2) ** 2;

        return (int) round($earthRadius * 2 * atan2(sqrt($a), sqrt(1 - $a)));
    }

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function sales()
    {
        return $this->hasMany(Sale::class);
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    public function expenses()
    {
        return $this->hasMany(Expense::class);
    }

    public function purchaseOrders()
    {
        return $this->hasMany(PurchaseOrder::class);
    }
}
