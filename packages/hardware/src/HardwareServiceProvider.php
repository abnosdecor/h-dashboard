<?php

namespace HDashboard\Hardware;

use HDashboard\Core\Modules\ModuleManifest;
use HDashboard\Core\Modules\ModuleServiceProvider;

/**
 * The hardware/IT module (issue #1693, Phase 1: hardware + maintenance + zabbix).
 *
 * Step 1 (skeleton): the module registers itself and its view/Livewire
 * location, but no code, route, table or menu item has moved yet. Each later
 * step adds its contribution to the manifest as it moves (docs/modularization/PLAN.md).
 */
class HardwareServiceProvider extends ModuleServiceProvider
{
    public const NAME = 'hardware';

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(name: self::NAME);
    }

    protected function bootModule(): void
    {
        $this->loadModuleViewsFrom(__DIR__.'/../resources/views');
    }
}
