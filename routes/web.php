<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\LoginController;
use App\Http\Controllers\ServiceRequestController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');

Route::post('/service-requests', [ServiceRequestController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('service-requests.store');

Route::middleware('guest')->group(function () {
    Route::get('/admin/login', [LoginController::class, 'show'])->name('login');
    Route::post('/admin/login', [LoginController::class, 'login'])
        ->middleware('throttle:5,1')
        ->name('login.attempt');
});

Route::middleware('auth')->group(function () {
    Route::get('/admin', [DashboardController::class, 'index'])->name('admin.dashboard');
    Route::patch('/admin/requests/{serviceRequest}', [DashboardController::class, 'update'])->name('admin.requests.update');
    Route::delete('/admin/requests/{serviceRequest}', [DashboardController::class, 'destroy'])->name('admin.requests.destroy');
    Route::post('/admin/logout', [LoginController::class, 'logout'])->name('logout');
});
