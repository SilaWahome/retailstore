<?php

use App\Models\Attendance;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('attendance:auto-close', function () {
    $closed = Attendance::autoCloseOpenShifts();
    $this->info("Auto-closed {$closed} open shift(s) using official closing time (" . Attendance::officeCloseTime() . ' ' . config('app.timezone') . ').');
})->purpose('Automatically close open attendance shifts at official office closing time (9:00 PM EAT)');

Schedule::command('hotel:refresh-revpar')->dailyAt('03:00');
