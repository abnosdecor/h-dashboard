<?php

namespace HDashboard\Core\Modules;

use Illuminate\Support\ServiceProvider;

/**
 * Base provider for an optional module package (issue #1693).
 *
 * When `config('modules.<name>')` is false the provider returns before
 * touching anything, so the deployment behaves exactly as if the package were
 * not installed (PLAN.md, D6).
 */
abstract class ModuleServiceProvider extends ServiceProvider
{
    abstract public function manifest(): ModuleManifest;

    final public function register(): void
    {
        if (! $this->enabled()) {
            return;
        }

        ModuleRegistry::bindInto($this->app);
        $this->app->make(ModuleRegistry::class)->register($this->manifest());

        $this->registerModule();
    }

    final public function boot(): void
    {
        if (! $this->enabled()) {
            return;
        }

        $this->bootModule();
    }

    public function enabled(): bool
    {
        return ModuleRegistry::enabledInConfig($this->manifest()->name);
    }

    protected function registerModule(): void {}

    protected function bootModule(): void {}
}
