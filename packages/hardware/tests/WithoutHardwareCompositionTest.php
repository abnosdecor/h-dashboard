<?php

use App\Models\Person;
use App\Models\Unit;
use App\Models\User;
use App\Services\UnitDeletionService;
use Database\Seeders\PermissionSeeder;
use HDashboard\Core\Modules\ModuleRegistry;
use HDashboard\Hardware\Models\Hardware;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Support\Compositions\WithoutHardwareTestCase;

uses(WithoutHardwareTestCase::class, RefreshDatabase::class);

/*
 * Issue #1693, Phase 1: a deployment without the hardware module registers none
 * of its menu entries, even for a user holding the module's permissions.
 */

test('the hardware module is not registered', function () {
    expect(app(ModuleRegistry::class)->has('hardware'))->toBeFalse()
        ->and(app(ModuleRegistry::class)->has('app'))->toBeTrue();
});

test('the sidebar has no hardware or zabbix entries even for permission holders', function () {
    $this->seed(PermissionSeeder::class);
    foreach (['manage_hardware', 'manage_zabbix', 'map'] as $name) {
        Permission::findOrCreate($name, 'web');
    }

    $unit = Unit::factory()->create();
    $person = Person::factory()->create(['u_id' => $unit->id]);
    $user = User::factory()->create(['n_code' => $person->n_code]);
    $user->givePermissionTo(['manage_hardware', 'manage_zabbix', 'map']);
    $user->units()->attach($unit->id, ['role' => 'staff', 'is_primary' => true]);

    $this->actingAs($user)->withoutVite();
    Session::put('current_unit_id', $unit->id);
    Session::put('current_unit_name', 'واحد تست');

    $html = Blade::render('<x-layouts.app>محتوا</x-layouts.app>');

    expect($html)->toContain('href="/maps/unit"')
        ->not->toContain('href="/hardware')
        ->not->toContain('href="/maintenance')
        ->not->toContain('href="/it/zabbix-devices');
});

test('the dashboard shows no zabbix sync banner without the hardware module', function () {
    $this->seed(PermissionSeeder::class);

    $unit = Unit::factory()->create();
    $person = Person::factory()->create(['u_id' => $unit->id]);
    $user = User::factory()->create(['n_code' => $person->n_code]);
    $user->units()->attach($unit->id, ['role' => 'staff', 'is_primary' => true]);

    DB::table('zabbix_sync_logs')->insert(['success' => true, 'ran_at' => now()]);

    $this->actingAs($user)->withoutVite();
    Session::put('current_unit_id', $unit->id);

    $this->get('/dashboard')->assertOk()->assertDontSee('sync زیبکس');
});

test('unit deletion impact counts no hardware without the hardware module', function () {
    $unit = Unit::factory()->create();
    $person = Person::factory()->create(['u_id' => $unit->id]);
    Hardware::factory()->create(['n_code' => $person->n_code]);

    expect(app(UnitDeletionService::class)->impact($unit)->hardware)->toBe(0);
});

test('the map dashboard renders no hardware filter or stat badge without the hardware module', function () {
    $this->seed(PermissionSeeder::class);

    $unit = Unit::factory()->create();
    $person = Person::factory()->create(['u_id' => $unit->id]);
    $user = User::factory()->create(['n_code' => $person->n_code]);
    $user->givePermissionTo('map');
    $user->units()->attach($unit->id, ['role' => 'staff', 'is_primary' => true]);

    $this->actingAs($user);
    Session::put('current_unit_id', $unit->id);

    Livewire::test('map.map-dashboard')
        ->assertOk()
        ->assertSee('واحدها')
        ->assertDontSee('filters.hardware_type', escape: false)
        ->assertDontSee('stats.hardware', escape: false);
});

test('the permissions and roles help pages do not document hardware permissions without the module', function () {
    $permissions = Blade::render('<x-help.content.permissions />');
    $roles = Blade::render('<x-help.content.roles />');

    expect($permissions)->not->toContain('>manage_hardware<')->not->toContain('>manage_zabbix<')
        ->and($roles)->not->toContain('<code>manage_hardware</code> برای');
});

test('the networks help page does not link to the zabbix devices page without the module', function () {
    expect(Blade::render('<x-help.content.networks />'))->not->toContain('/it/zabbix-devices');
});
