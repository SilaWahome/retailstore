<?php

return [
    'timezone' => env('APP_TIMEZONE', 'Africa/Kampala'),
    'office_open' => env('OFFICE_OPEN_TIME', '07:00'),   // 7:00 AM EAT
    'office_close' => env('OFFICE_CLOSE_TIME', '21:00'), // 9:00 PM EAT
    'late_grace_minutes' => (int) env('OFFICE_LATE_GRACE_MINUTES', 0),
];
