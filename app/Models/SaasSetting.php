<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SaasSetting extends Model
{
    protected $fillable = ['key', 'value'];

    public static function getValue(string $key, ?string $default = null): ?string
    {
        return static::where('key', $key)->value('value') ?? $default;
    }

    public static function setValue(string $key, string $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    public static function usdExchangeRateUgx(): float
    {
        $rate = (float) (static::getValue('usd_exchange_rate_ugx', '3700') ?: 3700);
        return $rate > 0 ? $rate : 3700.0;
    }

    public static function annualDiscountPercent(): float
    {
        $pct = (float) (static::getValue('annual_discount_percent', '20') ?? 20);
        return max(0.0, min(80.0, $pct));
    }

    /**
     * @return array<string, float>
     */
    public static function modulePricesUsd(): array
    {
        $defaults = [
            'core_pos' => 10.00,
            'hr_payroll' => 12.00,
            'restaurant' => 15.00,
            'hotel' => 25.00,
        ];

        $raw = static::getValue('module_prices_usd');
        if (!$raw) {
            return $defaults;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return $defaults;
        }

        foreach ($defaults as $k => $v) {
            if (isset($decoded[$k]) && is_numeric($decoded[$k])) {
                $defaults[$k] = round((float) $decoded[$k], 2);
            }
        }

        return $defaults;
    }
}
