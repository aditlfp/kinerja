<?php

use App\Http\Controllers\Mobile\PerformanceController;
use App\Http\Controllers\Mobile\PerformanceUploadController;
use App\Http\Middleware\EmployeeMenu;
use Illuminate\Support\Facades\Route;

Route::prefix('performance')->middleware(EmployeeMenu::class.':kinerja')->controller(PerformanceController::class)->group(function () {
    Route::get('calendar', 'calendar');
    Route::get('day', 'day');
    Route::get('images/{image}', 'image')->whereNumber('image');
    Route::get('target', 'target');
    Route::post('uploads/start', [PerformanceUploadController::class, 'start']);
    Route::post('uploads/chunk', [PerformanceUploadController::class, 'chunk']);
    Route::post('uploads/complete', [PerformanceUploadController::class, 'complete']);
    Route::post('tasks', 'create');
    Route::post('tasks/{id}', 'update')->whereNumber('id');
    Route::delete('tasks/{id}', 'remove')->whereNumber('id');
    Route::get('tasks/{id}/thread', 'thread')->whereNumber('id');
    Route::post('tasks/{id}/read', 'read')->whereNumber('id');
    Route::post('tasks/{id}/messages', 'reply')->whereNumber('id');
    Route::post('tasks/{id}/messages/{messageId}/confirm', 'confirm')->whereNumber(['id','messageId']);
    Route::delete('tasks/{id}/messages/{messageId}', 'retract')->whereNumber(['id','messageId']);
});

