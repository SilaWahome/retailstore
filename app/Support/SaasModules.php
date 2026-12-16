<?php

namespace App\Support;

use App\Models\SaasSetting;

class SaasModules
{
    /**
     * @return array<string, array{name:string, description:string, features:array<int, string>}>
     */
    public static function catalog(): array
    {
        return [
            'core_pos' => [
                'name' => 'Core Retail POS & Reports',
                'description' => 'Fast POS checkout, stock & inventory, expenses, customer debts, and PDF/Excel reports.',
                'features' => ['core_pos'],
            ],
            'hr_payroll' => [
                'name' => 'HR, Payroll & Biometric Attendance',
                'description' => 'Staff profile cards, PAYE/NSSF payroll, salary advances, payslips, and fingerprint/GPS clock-in.',
                'features' => ['hr_payroll', 'biometric_attendance'],
            ],
            'restaurant' => [
                'name' => 'Restaurant & Kitchen (KDS / Perishables)',
                'description' => '3D floor & table POS, KDS/KOT routing, recipe yields, par levels, waste logs, and 86 board.',
                'features' => [
                    'table_management', 'kot_printers', 'kds_display', 'split_billing',
                    'menu_modifiers', 'multi_station_kot', 'recipe_bom',
                ],
            ],
            'hotel' => [
                'name' => 'Hotel PMS & Availability Calendar',
                'description' => 'Room types, dated availability & rate fences, overbooking buffers, guest folios, and charge-to-room.',
                'features' => [
                    'room_booking', 'housekeeping_status', 'guest_folio',
                    'charge_to_room', 'advance_calendar', 'audit_trail',
                ],
            ],
        ];
    }

    /**
     * @return array<int, array{key:string, name:string, description:string, price_usd:float, features:array<int, string>}>
     */
    public static function allWithPricing(): array
    {
        $prices = SaasSetting::modulePricesUsd();
        $out = [];
        foreach (self::catalog() as $key => $info) {
            $out[] = [
                'key' => $key,
                'name' => $info['name'],
                'description' => $info['description'],
                'price_usd' => (float) ($prices[$key] ?? 0.0),
                'features' => $info['features'],
            ];
        }
        return $out;
    }

    /**
     * @param array<int, string> $selectedKeys
     */
    public static function featuresForModules(array $selectedKeys): array
    {
        $catalog = self::catalog();
        $features = [];
        foreach ($selectedKeys as $k) {
            if (isset($catalog[$k])) {
                foreach ($catalog[$k]['features'] as $f) {
                    $features[$f] = true;
                }
            }
        }
        return array_keys($features);
    }
}
