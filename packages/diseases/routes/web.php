<?php

use Illuminate\Support\Facades\Route;

// Moved from routes/web.php (issue #1693, Phase 0b.2). Same stack as the
// app's protected `unit_context` group: web + auth + unit_context.
Route::middleware(['web', 'auth', 'unit_context'])->group(function () {
    // مدیریت بیماری‌ها و فیلدهایشان (Issue #1242، فاز ۲) — ورودی منو در
    // فاز ۴ (#1246) آمد.
    Route::middleware('role_or_permission:manage_diseases')->group(function () {
        // Issue #1246، فاز ۴: دو صفحهٔ باقی‌مانده. گروه `unit_context` بیرونی
        // است (بالاتر)، پس `ValidateUnitContext` خودکار اعمال می‌شود.
        Route::livewire('/disease', 'disease.index')->name('disease.index');
        Route::livewire('/disease/create', 'disease.create')->name('disease.create');

        Route::livewire('/disease/manage', 'disease.manage')->name('disease.manage');
    });

    // پروندهٔ بیماران (Issue #1243، فاز ۲) — گروه جدا، نه تودرتو با
    // `disease.manage`/`map` (nesting = AND). صفحه unit-scoped نیست؛
    // دسترسی مستقیم فقط با همین پرمیژن است (اسپک §4.1). ورودی منو فاز ۴.
    Route::middleware('role_or_permission:manage_diseases')->group(function () {
        Route::livewire('/disease/patients', 'disease.patients')->name('disease.patients');
    });
});
