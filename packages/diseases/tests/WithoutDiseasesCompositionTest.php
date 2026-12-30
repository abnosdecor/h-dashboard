<?php

use App\Models\Person;
use App\Models\Unit;
use App\Models\User;
use App\Services\Backup\BackupService;
use App\Services\Backup\RestoreService;
use App\Support\Backup\TableRegistry;
use Database\Seeders\PermissionSeeder;
use HDashboard\Core\Help\HelpSections;
use HDashboard\Core\Modules\ModuleRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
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
        ->and(app(ModuleRegistry::class)->helpSections())->not->toContain('disease');
});

test('no disease route exists in the router', function () {
    $names = collect(Route::getRoutes()->getRoutes())->map(fn ($r) => $r->getName())->filter();

    expect($names->filter(fn ($n) => str_starts_with($n, 'disease.') || str_starts_with($n, 'api.gis.disease')))
        ->toBeEmpty();
});

test('disease web and api URLs answer 404', function (string $uri) {
    $this->get($uri)->assertNotFound();
})->with(['/disease', '/disease/create', '/disease/manage', '/disease/patients']);

test('disease api URLs answer 404', function (string $uri) {
    $this->getJson($uri)->assertNotFound();
})->with(['/api/gis/diseases', '/api/gis/disease-stats', '/api/gis/disease-map']);

test('the scheduler has no diseases entry', function () {
    $this->artisan('schedule:list')->doesntExpectOutputToContain('disease')->assertSuccessful();
});

test('the sidebar has no disease section even for a holder of manage_diseases', function () {
    $this->seed(PermissionSeeder::class);
    // The permission is not seeded without the module; create it to prove the
    // menu is gated by the registry and not only by the permission.
    Permission::findOrCreate('manage_diseases', 'web');
    Permission::findOrCreate('map', 'web');

    $unit = Unit::factory()->create();
    $person = Person::factory()->create(['u_id' => $unit->id]);
    $user = User::factory()->create(['n_code' => $person->n_code]);
    $user->givePermissionTo(['manage_diseases', 'map']);
    $user->units()->attach($unit->id, ['role' => 'staff', 'is_primary' => true]);

    $this->actingAs($user)->withoutVite();
    Session::put('current_unit_id', $unit->id);
    Session::put('current_unit_name', 'واحد تست');

    $html = Blade::render('<x-layouts.app>محتوا</x-layouts.app>');

    expect($html)->toContain('href="/maps/unit"')
        ->not->toContain('href="/disease')
        ->not->toContain('بیماری‌ها');
});

test('the disease tables are physically absent from the schema', function () {
    foreach (['diseases', 'disease_cases', 'disease_field_defs', 'patients'] as $table) {
        expect(Schema::hasTable($table))->toBeFalse("{$table} must not be migrated without the module.");
    }
});

test('a full backup and restore round trip works over the 28 core tables', function () {
    $unit = Unit::factory()->create();
    $person = Person::factory()->create(['n_code' => '1234567890', 'u_id' => $unit->id]);
    User::factory()->create(['id' => 1001, 'n_code' => $person->n_code]);

    $archive = app(BackupService::class)->exportAll();
    $result = app(RestoreService::class)->restoreArchive($archive->path);

    expect($result->full)->toBeTrue()
        ->and($result->tables)->toHaveCount(28)
        ->and(DB::table('units')->where('id', $unit->id)->count())->toBe(1)
        ->and(DB::table('users')->where('id', 1001)->where('n_code', '1234567890')->count())->toBe(1);
});

test('every registered seeder runs without the module and seeds no disease data', function () {
    expect(app(ModuleRegistry::class)->seeders())->not->toContain('HDashboard\Diseases\Database\Seeders\DiseaseSeeder');

    $this->seed(PermissionSeeder::class);
    foreach (app(ModuleRegistry::class)->seeders() as $seeder) {
        $this->seed($seeder);
    }

    expect(Permission::query()->where('name', 'manage_diseases')->exists())->toBeFalse()
        ->and(Schema::hasTable('diseases'))->toBeFalse();
});
