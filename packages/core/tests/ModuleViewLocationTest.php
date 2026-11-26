<?php

use HDashboard\Core\Modules\ModuleManifest;
use HDashboard\Core\Modules\ModuleServiceProvider;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class);

/*
 * Issue #1693, PLAN.md D9 — the Livewire discovery spike the reviewers asked
 * for instead of a STOP: single-file components living under a PACKAGE view
 * path resolve by their plain dot-name in both naming forms used in this repo
 * (`⚡name` and self-named `name/name.blade.php`), and their `@include`d
 * partials resolve too — through Livewire's own `addLocation()` API, no
 * framework workaround.
 */

beforeEach(function () {
    $provider = new class($this->app) extends ModuleServiceProvider
    {
        public function manifest(): ModuleManifest
        {
            return new ModuleManifest('modspike');
        }

        public function loadFrom(string $path): void
        {
            $this->loadModuleViewsFrom($path);
        }
    };

    $provider->loadFrom(__DIR__.'/Fixtures/views');
});

test('a zap-prefixed single-file component resolves from a package path', function () {
    Livewire::test('modspike.zap-form')
        ->assertSee('zap-form:0')
        ->assertSee('partial:from-zap')
        ->call('increment')
        ->assertSee('zap-form:1');
});

test('a self-named single-file component resolves from a package path', function () {
    Livewire::test('modspike.self-named')
        ->assertSee('self-named')
        ->assertSee('row:from-self-named');
});

test('core views keep precedence over package views', function () {
    expect(view()->getFinder()->getPaths()[0])->toBe(resource_path('views'));
});
