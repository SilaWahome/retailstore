<?php

use App\Http\Controllers\MobileAttendanceApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('mobile')->name('api.mobile.')->group(function () {
    Route::post('/login', [MobileAttendanceApiController::class, 'login'])->name('login');

    Route::middleware('mobile.auth')->group(function () {
        Route::get('/me', [MobileAttendanceApiController::class, 'me'])->name('me');
        Route::post('/logout', [MobileAttendanceApiController::class, 'logout'])->name('logout');
        Route::post('/attendance/qr-scan', [MobileAttendanceApiController::class, 'qrScan'])->name('attendance.qr_scan');
    });
});
