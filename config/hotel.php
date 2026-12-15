<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Use Dated Availability View (reservation_nights)
    |--------------------------------------------------------------------------
    | When true, room availability queries read from reservation_nights +
    | rooms (excluding ooo_reason) instead of legacy bookings overlap checks.
    */
    'use_availability_view' => env('HOTEL_USE_AVAILABILITY_VIEW', true),
];
