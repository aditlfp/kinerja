<?php

use App\Http\Controllers\DireksiMitraController;
use App\Http\Controllers\Mobile\DireksiController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Mobile\EmployeeDashboard;
use App\Http\Controllers\Mobile\SessionController;
use App\Http\Controllers\Mobile\PushTokenController;
use App\Http\Middleware\EmployeeMenu;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('mobile/v1')->group(function () {
    Route::post('login', [SessionController::class, 'login'])->middleware('throttle:10,1');
    Route::middleware(['auth:sanctum', EmployeeMenu::class, 'apdt'])->group(function () {
        Route::get('reminders', \App\Http\Controllers\Mobile\ReminderController::class);
        Route::post('logout', [SessionController::class, 'logout']);
        Route::get('session', fn (Request $request) => response()->json([
            'ok' => true,
            'user_id' => $request->user()->id,
            'server_time' => now()->toIso8601String(),
        ])->header('Cache-Control', 'no-store'))
            ->middleware('throttle:30,1');
        Route::post('push-tokens', [PushTokenController::class, 'store'])->middleware('throttle:20,1');
        Route::delete('push-tokens', [PushTokenController::class, 'destroy']);
        Route::get('direksi/mitra', DireksiMitraController::class)->name('mobile.direksi.mitra');
        Route::prefix('direksi')->name('mobile.direksi.')->controller(DireksiController::class)->group(function () {
            Route::get('{menu}', 'index')->name('index')->whereIn('menu', ['karyawan', 'absensi', 'izin', 'kontrak', 'kinerja', 'perintah-kinerja']);
            Route::get('export/{employee}', 'export')->whereNumber('employee')->name('export');
            Route::get('{menu}/{employee}', 'records')->name('records')->whereIn('menu', ['kinerja', 'perintah-kinerja'])->whereNumber('employee');
            Route::post('orders', 'order')->name('order');
            Route::post('score/{employee}', 'score')->name('score')->whereNumber('employee');
            Route::post('review/{item}', 'review')->name('review')->whereNumber('item');
            Route::post('contracts', 'contracts')->name('contracts');
        });
        Route::get('dashboard', [DashboardController::class, 'index'])->name('mobile.employee.dashboard');
        Route::post('rejected/{itemId}/open', [EmployeeDashboard::class, 'openRejected'])->middleware(EmployeeMenu::class.':kinerja')->whereNumber('itemId');
        Route::post('notifications/read-all', [EmployeeDashboard::class, 'readAll']);
        Route::post('notifications/{id}/read', [EmployeeDashboard::class, 'read']);
        Route::delete('notifications/{id}', [EmployeeDashboard::class, 'dismiss']);
        require __DIR__.'/mobile_attendance.php';
        require __DIR__.'/mobile_performance.php';
        require __DIR__.'/mobile_personal.php';
        require __DIR__.'/mobile_leader_cs.php';
    });
});
