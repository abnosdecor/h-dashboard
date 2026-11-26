<?php

namespace HDashboard\Core;

use HDashboard\Core\Modules\ModuleRegistry;
use Illuminate\Support\ServiceProvider;

/**
 * The always-installed core package (issue #1693, Phase 0a).
 *
 * For now it only owns the module registry; core code still lives in the root
 * `app/` and moves here domain by domain (docs/modularization/PLAN.md).
 */
class CoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        ModuleRegistry::bindInto($this->app);
    }
}
