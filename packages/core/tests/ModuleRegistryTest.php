<?php

use App\Support\Backup\TableRegistry;
use HDashboard\Core\Help\HelpSections;
use HDashboard\Core\Modules\ModuleManifest;
use HDashboard\Core\Modules\ModuleRegistry;
use Tests\TestCase;

uses(TestCase::class);

/*
 * Issue #1693, Phase 0a: the module registry every package registers with.
 */

test('the registry is a container singleton', function () {
    expect(app(ModuleRegistry::class))->toBe(app(ModuleRegistry::class));
});

test('the root app registers itself as a module', function () {
    expect(app(ModuleRegistry::class)->has('app'))->toBeTrue();
});

test('backup tables are the sorted union of every module', function () {
    $registry = new ModuleRegistry;
    $registry->register(new ModuleManifest('b_mod', backupTables: ['zeta', 'alpha']));
    $registry->register(new ModuleManifest('a_mod', backupTables: ['mid']));

    expect($registry->backupTables())->toBe(['alpha', 'mid', 'zeta'])
        ->and($registry->names())->toBe(['b_mod', 'a_mod']);
});

test('a module cannot be registered twice', function () {
    $registry = new ModuleRegistry;
    $registry->register(new ModuleManifest('twice'));

    expect(fn () => $registry->register(new ModuleManifest('twice')))->toThrow(LogicException::class);
});

test('two modules cannot claim the same backup table', function () {
    $registry = new ModuleRegistry;
    $registry->register(new ModuleManifest('first', backupTables: ['shared']));

    expect(fn () => $registry->register(new ModuleManifest('second', backupTables: ['shared'])))
        ->toThrow(LogicException::class, 'shared');
});

test('permissions are merged across modules', function () {
    $registry = new ModuleRegistry;
    $registry->register(new ModuleManifest('one', permissions: ['p1' => 'L1']));
    $registry->register(new ModuleManifest('two', permissions: ['p2' => 'L2']));

    expect($registry->permissions())->toBe(['p1' => 'L1', 'p2' => 'L2']);
});

test('a module name is a lowercase config key', function () {
    expect(fn () => new ModuleManifest('Bad-Name'))->toThrow(InvalidArgumentException::class);
});

test('the full composition backs up the same 32 tables as before the split', function () {
    // The pre-#1693 `TableRegistry::TABLES` const, verbatim.
    expect(app(TableRegistry::class)->tables())->toBe([
        'activity_log_archives',
        'activity_logs',
        'attachments',
        'boundaries',
        'daily_reports',
        'disease_cases',
        'disease_field_defs',
        'diseases',
        'estekhdams',
        'hardware_audits',
        'hardwares',
        'maintenance_schedules',
        'notifications',
        'patients',
        'persons',
        'radifs',
        'regions',
        'semats',
        'tahsils',
        'task_activities',
        'ticket_comment_reactions',
        'ticket_comments',
        'tickets',
        'todos',
        'unit_populations',
        'unit_type_relationships',
        'unit_types',
        'units',
        'user_units',
        'users',
        'zabbix_devices',
        'zabbix_sync_logs',
    ]);
});

test('help sections are every module contribution in registration order', function () {
    $registry = new ModuleRegistry;
    $registry->register(new ModuleManifest('b_mod', helpSections: ['zeta']));
    $registry->register(new ModuleManifest('a_mod', helpSections: ['alpha', 'beta']));

    expect($registry->helpSections())->toBe(['zeta', 'alpha', 'beta']);
});

test('the help registry appends module sections after the core config list', function () {
    $registry = new ModuleRegistry;
    $registry->register(new ModuleManifest('extra', helpSections: ['extra-section']));
    app()->instance(ModuleRegistry::class, $registry);
    config(['help.sections' => ['dashboard', 'units']]);

    expect(HelpSections::all())->toBe(['dashboard', 'units', 'extra-section']);
});

test('a help section cannot be registered by both core and a module', function () {
    $registry = new ModuleRegistry;
    $registry->register(new ModuleManifest('extra', helpSections: ['units']));
    app()->instance(ModuleRegistry::class, $registry);
    config(['help.sections' => ['dashboard', 'units']]);

    expect(fn () => HelpSections::all())->toThrow(LogicException::class);
});
