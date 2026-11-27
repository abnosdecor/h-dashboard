<?php

use App\Support\Backup\TableRegistry;
use Database\Seeders\PermissionSeeder;
use HDashboard\Core\Help\HelpSections;
use HDashboard\Core\Modules\ModuleRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\Compositions\WithoutDiseasesTestCase;

uses(WithoutDiseasesTestCase::class, RefreshDatabase::class);

/*
 * Issue #1693, Phase 0a: a deployment without the diseases module
 * (`HD_MODULE_DISEASES=false`, or the package not installed) registers none of
 * the module's contributions. Routes, menu and pages follow in Phase 0b, when
 * the code itself moves into the package.
 */

test('the diseases module is not registered', function () {
    expect(config('modules.diseases'))->toBeFalse()
        ->and(app(ModuleRegistry::class)->has('diseases'))->toBeFalse()
        ->and(app(ModuleRegistry::class)->has('app'))->toBeTrue();
});

test('the backup registry leaves the disease tables out', function () {
    $tables = app(TableRegistry::class)->tables();

    expect($tables)->toHaveCount(28)
        ->not->toContain('diseases')
        ->not->toContain('disease_cases')
        ->not->toContain('disease_field_defs')
        ->not->toContain('patients');
});

test('the restore order is computable over the reduced table set', function () {
    $order = app(TableRegistry::class)->topologicalOrder();

    expect($order)->toHaveCount(28)
        ->and(array_search('units', $order, true))->toBeLessThan(array_search('user_units', $order, true));
});

test('the permission seeder does not create manage_diseases', function () {
    $this->seed(PermissionSeeder::class);

    expect(Permission::query()->where('name', 'manage_diseases')->exists())->toBeFalse()
        ->and(Role::findByName('admin')->permissions->pluck('name'))->not->toContain('manage_diseases');
});

test('the database seeder has no disease reference seeder', function () {
    expect(app(ModuleRegistry::class)->seeders())->toBe([]);
});

test('the help registry has no disease section', function () {
    expect(HelpSections::all())->not->toContain('disease')
        ->and(app(ModuleRegistry::class)->helpSections())->toBe([]);
});
