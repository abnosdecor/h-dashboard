<?php

use Tests\Support\SourceRoots;
use Tests\TestCase;

uses(TestCase::class);

/*
 * Issue #1693: static guard tests scan package code too, never only `app/`
 * and `resources/views` — a moved file must not slip out from under a guard.
 */

test('php roots cover app and every package src', function () {
    expect(SourceRoots::phpRoots())
        ->toContain(base_path('app'), base_path('packages/core/src'), base_path('packages/diseases/src'));
});

test('view roots start with core views and never include test fixtures', function () {
    $roots = SourceRoots::viewRoots();

    expect($roots[0])->toBe(resource_path('views'));

    foreach ($roots as $root) {
        expect($root)->not->toContain('/tests/');
    }
});
