<?php

use HDashboard\Diseases\Http\Controllers\DiseaseMapController;
use Illuminate\Support\Facades\Route;

// Moved from routes/api.php (issue #1693, Phase 0b.2). Same stack as the
// app's `/api/gis` group: api + sanctum + throttle + `gis:read` + `map|bw`.
Route::prefix('api/gis')
    ->middleware(['api', 'auth:sanctum', 'throttle:api-user', 'ability:gis:read', 'role_or_permission:map|bw'])
    ->group(function () {
        // Disease layer (issue #1245) — same gate as the rest of the group:
        // `gis:read` + `map|bw`. Read-only aggregates, no `manage_diseases`.
        Route::get('/diseases', [DiseaseMapController::class, 'diseases'])->name('api.gis.diseases');
        Route::get('/disease-stats', [DiseaseMapController::class, 'stats'])->name('api.gis.disease-stats');
        Route::get('/disease-map', [DiseaseMapController::class, 'map'])->name('api.gis.disease-map');
    });
