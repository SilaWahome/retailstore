<?php

namespace App\Support;

class PayrollJurisdiction
{
    public static function all(): array
    {
        return [
            'UG' => [
                'code' => 'UG',
                'name' => 'Uganda',
                'currency_code' => 'UGX',
                'currency_symbol' => 'USh',
                'tax_authority' => 'URA',
                'supports_statutory_tables' => true,
                'phone_placeholder' => '+256 772 000 000',
                'location_placeholder' => 'Kampala, Uganda',
                'payroll_summary' => 'URA PAYE Progressive Bands + NSSF (5% Employee / 10% Employer)',
            ],
            'KE' => [
                'code' => 'KE',
                'name' => 'Kenya',
                'currency_code' => 'KES',
                'currency_symbol' => 'KSh',
                'tax_authority' => 'KRA',
                'supports_statutory_tables' => true,
                'phone_placeholder' => '+254 700 000 000',
                'location_placeholder' => 'Nairobi, Kenya',
                'payroll_summary' => 'KRA PAYE Progressive Bands + NSSF Tier I & II + SHIF (2.75%) + Housing Levy (1.5%)',
            ],
            'TZ' => [
                'code' => 'TZ',
                'name' => 'Tanzania',
                'currency_code' => 'TZS',
                'currency_symbol' => 'TSh',
                'tax_authority' => 'TRA',
                'supports_statutory_tables' => false,
                'phone_placeholder' => '+255 700 000 000',
                'location_placeholder' => 'Dar es Salaam, Tanzania',
                'payroll_summary' => 'Configurable Flat PAYE % + Social Security %',
            ],
            'RW' => [
                'code' => 'RW',
                'name' => 'Rwanda',
                'currency_code' => 'RWF',
                'currency_symbol' => 'FRw',
                'tax_authority' => 'RRA',
                'supports_statutory_tables' => false,
                'phone_placeholder' => '+250 780 000 000',
                'location_placeholder' => 'Kigali, Rwanda',
                'payroll_summary' => 'Configurable Flat PAYE % + Social Security %',
            ],
            'US' => [
                'code' => 'US',
                'name' => 'United States',
                'currency_code' => 'USD',
                'currency_symbol' => '$',
                'tax_authority' => 'IRS',
                'supports_statutory_tables' => false,
                'phone_placeholder' => '+1 (555) 000-0000',
                'location_placeholder' => 'New York, USA',
                'payroll_summary' => 'Configurable Flat Tax % + Social Security %',
            ],
            'GB' => [
                'code' => 'GB',
                'name' => 'United Kingdom',
                'currency_code' => 'GBP',
                'currency_symbol' => '£',
                'tax_authority' => 'HMRC',
                'supports_statutory_tables' => false,
                'phone_placeholder' => '+44 7700 900000',
                'location_placeholder' => 'London, UK',
                'payroll_summary' => 'Configurable Flat Tax % + National Insurance %',
            ],
        ];
    }

    public static function codes(): array
    {
        return array_keys(self::all());
    }

    public static function get(?string $code): array
    {
        $all = self::all();
        $upper = strtoupper(trim((string) $code));

        return $all[$upper] ?? $all['UG'];
    }

    public static function inferFromCurrency(?string $currencyCode): string
    {
        $upper = strtoupper(trim((string) $currencyCode));

        return match ($upper) {
            'KES' => 'KE',
            'TZS' => 'TZ',
            'RWF' => 'RW',
            'USD' => 'US',
            'GBP' => 'GB',
            default => 'UG',
        };
    }

    public static function defaultPolicyValues(string $countryCode): array
    {
        $upper = strtoupper(trim($countryCode));

        if ($upper === 'KE') {
            return [
                'country_code' => 'KE',
                'currency_code' => 'KES',
                'tax_calculation_mode' => 'statutory',
                'apply_paye' => true,
                'apply_nssf' => true,
                'apply_shif' => true,
                'apply_housing_levy' => true,
                'tax_rate_percent' => 10.00,
                'tax_exempt_threshold' => 24000.00,
                'personal_relief_amount' => 2400.00,
                'social_security_employee_percent' => 6.00,
                'social_security_employer_percent' => 6.00,
                'nssf_tier1_limit' => 9000.00,
                'nssf_tier2_limit' => 108000.00,
                'nssf_rate_percent' => 6.00,
                'shif_rate_percent' => 2.75,
                'shif_min_amount' => 300.00,
                'housing_levy_percent' => 1.50,
            ];
        }

        if ($upper === 'UG' || !in_array($upper, self::codes(), true)) {
            return [
                'country_code' => 'UG',
                'currency_code' => 'UGX',
                'tax_calculation_mode' => 'statutory',
                'apply_paye' => true,
                'apply_nssf' => true,
                'apply_shif' => false,
                'apply_housing_levy' => false,
                'tax_rate_percent' => 10.00,
                'tax_exempt_threshold' => 235000.00,
                'personal_relief_amount' => 0.00,
                'social_security_employee_percent' => 5.00,
                'social_security_employer_percent' => 10.00,
                'nssf_tier1_limit' => 0.00,
                'nssf_tier2_limit' => 0.00,
                'nssf_rate_percent' => 5.00,
                'shif_rate_percent' => 0.00,
                'shif_min_amount' => 0.00,
                'housing_levy_percent' => 0.00,
            ];
        }

        $country = self::get($upper);

        return [
            'country_code' => $country['code'],
            'currency_code' => $country['currency_code'],
            'tax_calculation_mode' => 'flat',
            'apply_paye' => true,
            'apply_nssf' => true,
            'apply_shif' => false,
            'apply_housing_levy' => false,
            'tax_rate_percent' => 10.00,
            'tax_exempt_threshold' => 0.00,
            'personal_relief_amount' => 0.00,
            'social_security_employee_percent' => 5.00,
            'social_security_employer_percent' => 10.00,
            'nssf_tier1_limit' => 0.00,
            'nssf_tier2_limit' => 0.00,
            'nssf_rate_percent' => 5.00,
            'shif_rate_percent' => 0.00,
            'shif_min_amount' => 0.00,
            'housing_levy_percent' => 0.00,
        ];
    }

    public static function calculateKenyaNssf(
        float $pensionablePay,
        float $tier1Limit = 9000.0,
        float $tier2Limit = 108000.0,
        float $ratePercent = 6.0
    ): array {
        $pay = max(0.0, $pensionablePay);
        $rate = max(0.0, $ratePercent) / 100.0;
        $t1Cap = max(0.0, $tier1Limit);
        $t2Cap = max($t1Cap, $tier2Limit);

        $tier1 = round(min($pay, $t1Cap) * $rate, 2);
        $tier2 = round(max(0.0, min($pay, $t2Cap) - $t1Cap) * $rate, 2);

        return [
            'tier1' => $tier1,
            'tier2' => $tier2,
            'total' => round($tier1 + $tier2, 2),
        ];
    }

    public static function calculateKenyaPaye(float $taxableIncome, float $personalRelief = 2400.0): array
    {
        $income = max(0.0, $taxableIncome);
        if ($income <= 0.0) {
            return [
                'gross_tax' => 0.0,
                'tax_relief' => 0.0,
                'tax_payable' => 0.0,
            ];
        }

        $tax = 0.0;

        // Band 1: First 24,000 @ 10%
        $band1 = min($income, 24000.0);
        $tax += $band1 * 0.10;

        // Band 2: Next 8,333 (24,001 - 32,333) @ 25%
        if ($income > 24000.0) {
            $band2 = min($income - 24000.0, 8333.0);
            $tax += $band2 * 0.25;
        }

        // Band 3: Next 467,667 (32,334 - 500,000) @ 30%
        if ($income > 32333.0) {
            $band3 = min($income - 32333.0, 467667.0);
            $tax += $band3 * 0.30;
        }

        // Band 4: Next 300,000 (500,001 - 800,000) @ 32.5%
        if ($income > 500000.0) {
            $band4 = min($income - 500000.0, 300000.0);
            $tax += $band4 * 0.325;
        }

        // Band 5: Above 800,000 @ 35%
        if ($income > 800000.0) {
            $tax += ($income - 800000.0) * 0.35;
        }

        $grossTax = round($tax, 2);
        $taxRelief = $grossTax > 0.0 ? round(min($grossTax, max(0.0, $personalRelief)), 2) : 0.0;
        $taxPayable = round(max(0.0, $grossTax - $taxRelief), 2);

        return [
            'gross_tax' => $grossTax,
            'tax_relief' => $taxRelief,
            'tax_payable' => $taxPayable,
        ];
    }

    public static function calculateUgandaPaye(float $taxableIncome): array
    {
        $income = max(0.0, $taxableIncome);
        $tax = 0.0;

        if ($income <= 235000.0) {
            $tax = 0.0;
        } elseif ($income <= 335000.0) {
            $tax = ($income - 235000.0) * 0.10;
        } elseif ($income <= 410000.0) {
            $tax = 10000.0 + ($income - 335000.0) * 0.20;
        } elseif ($income <= 10000000.0) {
            $tax = 25000.0 + ($income - 410000.0) * 0.30;
        } else {
            $tax = 2902000.0 + ($income - 10000000.0) * 0.40;
        }

        $rounded = round($tax, 2);

        return [
            'gross_tax' => $rounded,
            'tax_relief' => 0.0,
            'tax_payable' => $rounded,
        ];
    }
}
