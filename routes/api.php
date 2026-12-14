<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ComplaintController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\TechnicianController;
use App\Http\Controllers\WebsiteRequestController;
use Illuminate\Support\Facades\Route;

Route::get('/health', [HealthController::class, 'show']);

Route::post('/auth/login', [AuthController::class, 'login']);
Route::get('/auth/me', [AuthController::class, 'me'])->middleware('auth.jwt');

Route::middleware(['auth.jwt', 'role:ADMIN'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'show']);

    Route::get('/technicians', [TechnicianController::class, 'index']);
    Route::post('/technicians', [TechnicianController::class, 'store']);
    Route::get('/technicians/{id}', [TechnicianController::class, 'show']);
    Route::put('/technicians/{id}', [TechnicianController::class, 'update']);
    Route::patch('/technicians/{id}/status', [TechnicianController::class, 'setStatus']);
});

Route::middleware('auth.jwt')->group(function () {
    Route::get('/home', [HomeController::class, 'show']);
    Route::get('/history', [HomeController::class, 'history']);

    Route::get('/complaints', [ComplaintController::class, 'index']);
    Route::get('/complaints/lookup', [ComplaintController::class, 'lookup']);
    Route::get('/complaints/{id}', [ComplaintController::class, 'show']);

    Route::post('/complaints', [ComplaintController::class, 'store'])->middleware('role:ADMIN');
    Route::put('/complaints/{id}', [ComplaintController::class, 'update'])->middleware('role:ADMIN');
    Route::patch('/complaints/{id}/assign', [ComplaintController::class, 'assign'])->middleware('role:ADMIN');
    Route::patch('/complaints/{id}/summary', [ComplaintController::class, 'updateSummary']);
    Route::patch('/complaints/{id}/status', [ComplaintController::class, 'updateStatus']);

    Route::post('/complaints/{id}/photos', [ComplaintController::class, 'uploadPhotos']);
    Route::delete('/complaints/{id}/photos/{photoId}', [ComplaintController::class, 'destroyPhoto'])->middleware('role:ADMIN');

    Route::get('/service-requests', [WebsiteRequestController::class, 'index']);
    Route::get('/service-requests/lookup', [WebsiteRequestController::class, 'lookup']);
    Route::get('/service-requests/{id}', [WebsiteRequestController::class, 'show']);
    Route::patch('/service-requests/{id}/status', [WebsiteRequestController::class, 'updateStatus'])->middleware('role:ADMIN');

    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::patch('/notifications/read-all', [NotificationController::class, 'markAllRead']);
    Route::patch('/notifications/{id}/read', [NotificationController::class, 'markRead']);
});
