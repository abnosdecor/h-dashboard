<?php

use HDashboard\Hardware\Http\Controllers\Api\HardwareExportController;
use Illuminate\Support\Facades\Route;

// Moved from routes/web.php (issue #1693, Phase 1 step 3). Same stacks as the
// app's: the hardware pages sit directly under `web` + `auth`; the Zabbix
// admin page sits in the protected `unit_context` group.

// Hardware routes — require authentication and manage_hardware permission
// (Issue #216: guests must NOT see sensitive hardware data)
Route::middleware(['web', 'auth', 'role_or_permission:manage_hardware'])->group(function () {
    Route::livewire('/hardware', 'hardware.index');
    Route::livewire('/hardware/import', 'hardware.import-hardware.import-hardware')->name('hardware.import');
    Route::get('/hardware/export', [HardwareExportController::class, 'export'])
        ->middleware('throttle:web-downloads')
        ->name('hardware.export');
    Route::livewire('/maintenance', 'maintenance.index')->name('maintenance.index');
});

Route::middleware(['web', 'auth', 'unit_context'])->group(function () {
    // مدیریت دستگاه‌های مانیتورینگ زبیکس (Issue #698) — مشاهده صفحات
    // شبکه/بی‌سیم همچنان پشت `map` است؛ مدیریت فقط برای دارندگان manage_zabbix.
    Route::middleware('role_or_permission:manage_zabbix')->group(function () {
        Route::livewire('/it/zabbix-devices', 'it/zabbix-devices')->name('it.zabbix-devices');
    });
});
