<?php

use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CarrierController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ExceptionController;
use App\Http\Controllers\Api\LocationController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PortCallController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\ShipmentController;
use App\Http\Controllers\Api\TrackingController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\VesselController;
use App\Http\Controllers\Api\VesselIntegrationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes - CargoTrace Platform
|--------------------------------------------------------------------------
|
| All endpoints here are automatically prefixed with /api.
| Authentication is managed through Laravel Sanctum bearer tokens.
|
*/

// Public Authentication Endpoints
Route::post('/register', [AuthController::class, 'register'])->name('api.register');
Route::post('/login', [AuthController::class, 'login'])->name('api.login');

// Protected API Endpoints
Route::middleware('auth:sanctum')->group(function () {
    // Auth Session
    Route::post('/logout', [AuthController::class, 'logout'])->name('api.logout');
    Route::get('/user', [AuthController::class, 'user'])->name('api.user');

    // User Management (Admin only)
    Route::apiResource('users', UserController::class)
        ->middleware('role:ADMIN')
        ->names('api.users');

    // Master Data (Read-only for customer, manageable by Admin/Operator)
    Route::get('/carriers', [CarrierController::class, 'index'])->name('api.carriers.index');
    Route::post('/carriers', [CarrierController::class, 'store'])
        ->middleware('role:ADMIN,OPERATOR')
        ->name('api.carriers.store');
    Route::get('/locations', [LocationController::class, 'index'])->name('api.locations.index');
    Route::post('/locations', [LocationController::class, 'store'])
        ->middleware('role:ADMIN,OPERATOR')
        ->name('api.locations.store');
    Route::get('/ports', [LocationController::class, 'index'])->name('api.ports.index');
    Route::get('/vessels', [VesselController::class, 'index'])->name('api.vessels.index');
    Route::get('/vessels/{vessel}', [VesselController::class, 'show'])->name('api.vessels.show');
    Route::get('/vessels/{vessel}/positions', [VesselController::class, 'positions'])->name('api.vessels.positions');

    // External Integration (Open Waters AIS, AIS Trail Port Calls, & Python AIS Collector)
    Route::post('/integrations/vessel-positions', [VesselIntegrationController::class, 'updatePosition'])
        ->middleware('role:ADMIN,OPERATOR')
        ->name('api.integrations.vessel_positions');
    Route::post('/integrations/ais/sync', [VesselIntegrationController::class, 'syncOpenWatersAis'])
        ->middleware('role:ADMIN,OPERATOR')
        ->name('api.integrations.ais.sync');
    Route::post('/integrations/port-calls/sync', [VesselIntegrationController::class, 'syncPortCalls'])
        ->middleware('role:ADMIN,OPERATOR')
        ->name('api.integrations.port_calls.sync');
    Route::get('/integrations/data-sources', [VesselIntegrationController::class, 'dataSources'])
        ->name('api.integrations.data_sources');

    // Port Calls (Scoped strictly for Customer role)
    Route::get('/port-calls', [PortCallController::class, 'index'])->name('api.port_calls.index');

    // Shipments
    Route::get('/shipments', [ShipmentController::class, 'index'])->name('api.shipments.index');
    Route::post('/shipments', [ShipmentController::class, 'store'])
        ->middleware('role:ADMIN,OPERATOR')
        ->name('api.shipments.store');
    Route::get('/shipments/{shipment}', [ShipmentController::class, 'show'])->name('api.shipments.show');
    Route::match(['put', 'patch'], '/shipments/{shipment}', [ShipmentController::class, 'update'])
        ->middleware('role:ADMIN,OPERATOR')
        ->name('api.shipments.update');
    Route::patch('/shipments/{shipment}/status', [ShipmentController::class, 'updateStatus'])
        ->middleware('role:ADMIN,OPERATOR')
        ->name('api.shipments.status');
    Route::delete('/shipments/{shipment}', [ShipmentController::class, 'destroy'])
        ->middleware('role:ADMIN')
        ->name('api.shipments.destroy');

    // Tracking Management
    Route::get('/shipments/{shipment}/tracking', [TrackingController::class, 'index'])->name('api.tracking.index');
    Route::post('/shipments/{shipment}/tracking', [TrackingController::class, 'store'])
        ->middleware('role:ADMIN,OPERATOR')
        ->name('api.tracking.store');

    // Exception Management
    Route::get('/shipments/{shipment}/exceptions', [ExceptionController::class, 'index'])->name('api.exceptions.index');
    Route::post('/shipments/{shipment}/exceptions', [ExceptionController::class, 'store'])
        ->middleware('role:ADMIN,OPERATOR')
        ->name('api.exceptions.store');
    Route::patch('/exceptions/{exception}', [ExceptionController::class, 'update'])
        ->middleware('role:ADMIN,OPERATOR')
        ->name('api.exceptions.update');
    Route::patch('/exceptions/{exception}/investigate', [ExceptionController::class, 'investigate'])
        ->middleware('role:ADMIN,OPERATOR')
        ->name('api.exceptions.investigate');
    Route::patch('/exceptions/{exception}/resolve', [ExceptionController::class, 'resolve'])
        ->middleware('role:ADMIN,OPERATOR')
        ->name('api.exceptions.resolve');

    // Dashboard Metrics
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('api.dashboard');

    // Notifications
    Route::get('/notifications', [NotificationController::class, 'index'])->name('api.notifications.index');
    Route::patch('/notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->name('api.notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('api.notifications.read_all');

    // Audit Logs (Admin & Operator only)
    Route::get('/audit-logs', [AuditLogController::class, 'index'])
        ->middleware('role:ADMIN,OPERATOR')
        ->name('api.audit_logs.index');

    // Account, Security, Preferences & Admin System Settings
    Route::prefix('settings')->name('api.settings.')->group(function () {
        Route::get('/', [SettingsController::class, 'index'])->name('index');
        Route::patch('/profile', [SettingsController::class, 'updateProfile'])->name('profile.update');
        Route::put('/password', [SettingsController::class, 'updatePassword'])->name('password.update');
        Route::put('/preferences', [SettingsController::class, 'updatePreferences'])->name('preferences.update');
        Route::get('/system', [SettingsController::class, 'system'])
            ->middleware('role:ADMIN')
            ->name('system.index');
        Route::put('/system', [SettingsController::class, 'updateSystem'])
            ->middleware('role:ADMIN')
            ->name('system.update');
    });
});
