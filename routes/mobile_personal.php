<?php

use App\Http\Controllers\Mobile\PersonalController;
use App\Http\Middleware\EmployeeMenu;
use Illuminate\Support\Facades\Route;

Route::controller(PersonalController::class)->group(function () {
    Route::get('rating', 'rating')->middleware(EmployeeMenu::class.':rating');
    Route::get('rating/history', 'history')->middleware(EmployeeMenu::class.':rating');
    Route::get('profile', 'profile');
    Route::post('profile', 'updateProfile')->middleware('throttle:10,1');
    Route::get('slip', 'slip');
    Route::get('slip/pdf', 'slipPdf')->middleware('throttle:15,1');
    Route::get('kontrak', 'contract');
    Route::post('kontrak', 'apply')->middleware([EmployeeMenu::class.':kontrak', 'throttle:10,1']);
    Route::get('kontrak/pdf', 'contractPdf')->middleware('throttle:15,1');
    Route::post('kontrak/sign', 'sign')->middleware('throttle:10,1');
});
