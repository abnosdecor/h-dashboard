<?php

/*
|--------------------------------------------------------------------------
| Module composition (issue #1693)
|--------------------------------------------------------------------------
|
| Which optional h-dashboard packages this deployment runs. Every package
| under `packages/` stays in composer.lock; a package whose flag is false
| registers nothing — no routes, tables, menu items, permissions, abilities,
| scheduled tasks or backup tables — exactly as if it were not installed.
| A package that is not installed at all needs no flag. Core is always on.
| See docs/modularization/PLAN.md (decision D6).
|
*/

return [

    'diseases' => (bool) env('HD_MODULE_DISEASES', true),
    'hardware' => (bool) env('HD_MODULE_HARDWARE', true),

];
