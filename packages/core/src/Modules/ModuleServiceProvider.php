<?php

namespace HDashboard\Core\Modules;

use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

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

    /**
     * Make a package's views resolvable under their existing names (PLAN.md, D9).
     *
     * `<path>/livewire` becomes a Livewire component location, so a single-file
     * component at `<path>/livewire/disease/index.blade.php` keeps its
     * dot-name `disease.index` (both the `⚡name` and the self-named
     * `name/name.blade.php` forms resolve, exactly as under
     * `resources/views/livewire`). `<path>` itself is appended to the Blade
     * finder, so `@include('livewire.disease._case-fields')` and
     * `components.help.content.disease` resolve without a namespace prefix.
     * Root `resources/views` stays first: a package can never shadow a core view.
     */
    protected function loadModuleViewsFrom(string $path): void
    {
        View::addLocation($path);

        if (is_dir($path.'/livewire')) {
            Livewire::addLocation(viewPath: $path.'/livewire');
        }
    }

    protected function registerModule(): void {}

    protected function bootModule(): void {}
}
