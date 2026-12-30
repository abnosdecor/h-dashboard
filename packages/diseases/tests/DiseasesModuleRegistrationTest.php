<?php

use App\Support\Backup\TableRegistry;
use Database\Seeders\PermissionSeeder;
use HDashboard\Core\Help\HelpSections;
use HDashboard\Core\Modules\ModuleRegistry;
use HDashboard\Diseases\Database\Seeders\DiseaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * Issue #1693, Phase 0a: with the diseases package installed and enabled (the
 * default composition) its registrations are all present.
 */

test('the diseases module is registered', function () {
    expect(app(ModuleRegistry::class)->has('diseases'))->toBeTrue();
});

test('the backup covers the four disease tables', function () {
    expect(app(TableRegistry::class)->tables())
        ->toContain('diseases', 'disease_cases', 'disease_field_defs', 'patients')
        ->toHaveCount(32);
});

test('the permission seeder creates manage_diseases and grants it to admin', function () {
    $this->seed(PermissionSeeder::class);

    expect(Permission::query()->where('name', 'manage_diseases')->exists())->toBeTrue()
        ->and(Role::findByName('admin')->hasPermissionTo('manage_diseases'))->toBeTrue();
});

test('the database seeder runs the disease reference seeder', function () {
    expect(app(ModuleRegistry::class)->seeders())->toContain(DiseaseSeeder::class);
});

test('the help registry lists the disease section', function () {
    expect(app(ModuleRegistry::class)->helpSections())->toContain('disease')
        ->and(HelpSections::all())->toContain('disease')
        ->and(config('help.sections'))->not->toContain('disease');
});

test('the registered seeders seed the disease catalog and the permission', function () {
    $this->seed(PermissionSeeder::class);
    foreach (app(ModuleRegistry::class)->seeders() as $seeder) {
        $this->seed($seeder);
    }

    expect(Permission::query()->where('name', 'manage_diseases')->exists())->toBeTrue()
        ->and(DB::table('diseases')->count())->toBeGreaterThan(0);
});
