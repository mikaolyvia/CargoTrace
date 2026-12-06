<?php

use App\Http\Controllers\Web\AuditLogWebController;
use App\Http\Controllers\Web\AuthWebController;
use App\Http\Controllers\Web\DashboardWebController;
use App\Http\Controllers\Web\NotificationWebController;
use App\Http\Controllers\Web\SettingsWebController;
use App\Http\Controllers\Web\ShipmentWebController;
use App\Http\Controllers\Web\TrackingWebController;
use Illuminate\Support\Facades\Route;

// Authentication & Multi-Role Switching
Route::get('/login', [AuthWebController::class, 'showLoginForm'])->name('login');
Route::post('/login', [AuthWebController::class, 'login'])->name('login.post');
Route::get('/register', [AuthWebController::class, 'showRegisterForm'])->name('register');
Route::post('/register', [AuthWebController::class, 'register'])->name('register.post');
Route::match(['get', 'post'], '/logout', [AuthWebController::class, 'logout'])->name('logout');
Route::post('/switch-role/{role}', [AuthWebController::class, 'switchRole'])->name('auth.switch_role');

// In-App Notifications
Route::get('/notifications', [NotificationWebController::class, 'index'])->name('notifications.index');
Route::post('/notifications/{notification}/read', [NotificationWebController::class, 'markAsRead'])->name('notifications.read');
Route::post('/notifications/read-all', [NotificationWebController::class, 'markAllAsRead'])->name('notifications.read_all');

// Regulatory Audit Trail & Activity Logs (Admin & Operator)
Route::get('/audit-logs', [AuditLogWebController::class, 'index'])->name('audit.index');

// Core Web Views
Route::get('/', [DashboardWebController::class, 'index'])->name('home');
Route::get('/dashboard', [DashboardWebController::class, 'index'])->name('dashboard');

// Shipment Web CRUD Operations (Create & Update Status for Operator/Admin, Delete for Admin Only)
Route::post('/shipments', [ShipmentWebController::class, 'store'])
    ->middleware(['auth', 'role:ADMIN,OPERATOR'])
    ->name('shipments.store');
Route::patch('/shipments/{shipment}/status', [ShipmentWebController::class, 'updateStatus'])
    ->middleware(['auth', 'role:ADMIN,OPERATOR'])
    ->name('shipments.update_status');
Route::delete('/shipments/{shipment}', [ShipmentWebController::class, 'destroy'])
    ->middleware(['auth', 'role:ADMIN'])
    ->name('shipments.destroy');

Route::get('/tracking-map', [TrackingWebController::class, 'index'])->name('tracking.map');
Route::get('/tracking-map/export', [TrackingWebController::class, 'export'])->name('tracking.export');
Route::post('/tracking-map/simulate-ais', [TrackingWebController::class, 'simulateAis'])->name('tracking.simulate_ais');
Route::post('/tracking-map/sync-ais', [TrackingWebController::class, 'syncRealAis'])
    ->middleware(['auth', 'role:ADMIN,OPERATOR'])
    ->name('tracking.sync_ais');
Route::post('/tracking-map/sync-port-calls', [TrackingWebController::class, 'syncPortCalls'])
    ->middleware(['auth', 'role:ADMIN,OPERATOR'])
    ->name('tracking.sync_port_calls');

Route::get('/tracking', [TrackingWebController::class, 'index'])->name('tracking.index');
Route::get('/track', [TrackingWebController::class, 'index'])->name('tracking.track');

// User Account, Security, Preferences & Admin System Settings
Route::middleware('auth')->prefix('settings')->name('settings.')->group(function () {
    Route::get('/', [SettingsWebController::class, 'index'])->name('index');
    Route::patch('/profile', [SettingsWebController::class, 'updateProfile'])->name('profile.update');
    Route::put('/password', [SettingsWebController::class, 'updatePassword'])->name('password.update');
    Route::put('/preferences', [SettingsWebController::class, 'updatePreferences'])->name('preferences.update');
    Route::post('/tokens', [SettingsWebController::class, 'storeToken'])->name('tokens.store');
    Route::delete('/tokens/{tokenId}', [SettingsWebController::class, 'destroyToken'])->name('tokens.destroy');
    Route::post('/tokens/revoke-all', [SettingsWebController::class, 'revokeAllTokens'])->name('tokens.revoke_all');
    Route::put('/system', [SettingsWebController::class, 'updateSystemSettings'])->name('system.update');
    Route::post('/users', [SettingsWebController::class, 'storeUser'])->name('users.store');
    Route::patch('/users/{targetUser}', [SettingsWebController::class, 'updateUser'])->name('users.update');
    Route::delete('/users/{targetUser}', [SettingsWebController::class, 'destroyUser'])->name('users.destroy');
});
