<?php

use HDashboard\Core\Modules\ModuleRegistry;
use HDashboard\Hardware\HardwareServiceProvider;
use Tests\TestCase;

uses(TestCase::class);

/*
 * Issue #1693 Phase 1, step 1: the hardware package is discovered, gated by
 * `config('modules.hardware')` and registers its manifest — nothing has moved yet.
 */

it('registers the hardware module in the registry', function () {
    expect(app(ModuleRegistry::class)->has('hardware'))->toBeTrue()
        ->and(config('modules.hardware'))->toBeTrue();
});

it('names its manifest after the config gate', function () {
    expect((new HardwareServiceProvider(app()))->manifest()->name)->toBe('hardware');
});
