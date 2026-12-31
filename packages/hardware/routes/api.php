<?php

use HDashboard\Hardware\Http\Controllers\Api\GisHardwareController;
use HDashboard\Hardware\Http\Controllers\Api\HardwareAuditController;
use HDashboard\Hardware\Http\Controllers\Api\HardwareController;
use HDashboard\Hardware\Http\Controllers\Api\MultiLatestValueController;
use HDashboard\Hardware\Http\Controllers\Api\TrafficController;
use Illuminate\Support\Facades\Route;

// Moved from routes/api.php (issue #1693, Phase 1 step 3). Same stack as the
// app's protected API group: api + sanctum + throttle.
Route::prefix('api')->middleware(['api', 'auth:sanctum', 'throttle:api-user'])->group(function () {
    // GIS hardware layer (#690, #1743): gis:read + map|bw + manage_hardware.
    Route::prefix('gis')->middleware(['ability:gis:read', 'role_or_permission:map|bw'])->group(function () {
        Route::get('/hardware', [GisHardwareController::class, 'index'])
            ->middleware('role_or_permission:manage_hardware')
            ->name('api.gis.hardware');
    });

    // Zabbix / Traffic API routes — ability:traffic:read (Issue #690)
    Route::middleware(['ability:traffic:read', 'role_or_permission:map|bw'])->group(function () {
        Route::get('/zabbix/traffic', [TrafficController::class, 'index']);
        Route::get('/zabbix/multi-latest', [MultiLatestValueController::class, 'index']);
    });

    // Hardware API routes — ability:hardware:read (Issue #690)
    Route::prefix('hardware')->middleware(['ability:hardware:read', 'role_or_permission:manage_hardware'])->group(function () {
        Route::get('/', [HardwareController::class, 'index']);
        Route::get('/stats', [HardwareController::class, 'stats']);
        Route::get('/{hardware}', [HardwareController::class, 'show']);

        Route::middleware(['abilities:hardware:write', 'role_or_permission:manage_hardware'])->group(function () {
            Route::post('/', [HardwareController::class, 'store']);
            Route::match(['put', 'patch'], '/{hardware}', [HardwareController::class, 'update']);
            Route::delete('/{hardware}', [HardwareController::class, 'destroy']);
            Route::post('/bulk-mark', [HardwareController::class, 'bulkMark']);
            Route::post('/bulk-delete', [HardwareController::class, 'bulkDelete']);
        });

        // Hardware Audit Trail
        Route::get('/{hardware}/audits', [HardwareAuditController::class, 'index']);
        Route::get('/{hardware}/audits/export', [HardwareAuditController::class, 'export']);
        Route::get('/{hardware}/audits/{audit}', [HardwareAuditController::class, 'show']);

        Route::middleware(['abilities:hardware:write', 'role_or_permission:manage_hardware'])->group(function () {
            Route::post('/{hardware}/audits/{audit}/rollback', [HardwareAuditController::class, 'rollback']);
            Route::post('/audits/{audit}/restore-record', [HardwareAuditController::class, 'restoreRecord']);
        });
    });
});
