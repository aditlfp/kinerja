<?php

use App\Http\Controllers\Mobile\LeaderCsController;
use App\Http\Controllers\Mobile\LeaderCsRekapController;
use Illuminate\Support\Facades\Route;

Route::prefix('leader-cs')->controller(LeaderCsController::class)->group(function () {
    Route::get('reports', 'reports');
    Route::get('employees', 'employees');
    Route::get('attendance', 'attendance');
    Route::get('attendance/{attendance}/route', 'attendanceRoute')->whereNumber('attendance');
    Route::get('leaves', 'leaves');
    Route::post('leaves/{leave}/decision', 'decideLeave')->whereNumber('leave')
        ->middleware('throttle:20,1');
    Route::get('prayers', 'prayers');
    Route::post('prayers', 'submitPrayer')->middleware('throttle:10,1');
    Route::get('ratings', 'ratings');
    Route::get('ratings/{userId}/history', 'ratingHistory')->whereNumber('userId');
    Route::post('ratings/{userId}', 'rate')->whereNumber('userId')
        ->middleware('throttle:20,1');
    Route::get('checklists', 'checklists');
    Route::get('checklists/areas', 'checklistAreas');
    Route::post('checklists', 'createChecklist')->middleware('throttle:20,1');
    Route::post('checklists/{checklist}', 'updateChecklist')->whereNumber('checklist');
    Route::delete('checklists/{checklist}', 'deleteChecklist')->whereNumber('checklist');
    Route::post('checklists/{checklist}/approve', 'approveChecklist')->whereNumber('checklist')
        ->middleware('throttle:10,1');
    Route::get('slips', 'slips');
});

Route::prefix('leader-cs/recap')->controller(LeaderCsRekapController::class)->group(function () {
    Route::get('', 'overview');
    Route::get('{type}', 'index');
    Route::post('{type}', 'save')->middleware('throttle:20,1');
    Route::post('{type}/{id}', 'save')->whereNumber('id')->middleware('throttle:20,1');
    Route::delete('{type}/{id}', 'delete')->whereNumber('id');
    Route::post('{type}/submit-all', 'submitAll')->middleware('throttle:20,1');
    Route::post('{type}/{id}/decision', 'decision')->whereNumber('id')->middleware('throttle:20,1');
    Route::post('{type}/{id}/submit', 'submit')->whereNumber('id')->middleware('throttle:20,1');
});
