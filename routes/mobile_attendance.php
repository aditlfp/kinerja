<?php

use App\Http\Controllers\Mobile\AttendanceController;
use App\Http\Controllers\Mobile\OfflineAttendanceController;
use Illuminate\Support\Facades\Route;

Route::controller(AttendanceController::class)->group(function () {
    Route::get('attendance', 'attendance');
    Route::post('attendance/check-in', 'checkIn');
    Route::post('attendance/offline-events', [OfflineAttendanceController::class, 'store']);
    Route::get('attendance/history', 'history');
    Route::post('attendance/{id}/check-out', 'checkOut')->whereNumber('id');
    Route::get('attendance/prayer', 'prayerTime');
    Route::post('attendance/{id}/prayer', 'pray')->whereNumber('id');
    Route::get('leave', 'leaveForm');
    Route::post('leave', 'submitLeave');
    Route::get('leave/history', 'leaveHistory');
});

Route::post('attendance/{attendance}/locations', [\App\Http\Controllers\AttendanceTrackingController::class, 'upload'])
    ->whereNumber('attendance')->middleware('throttle:30,1');
