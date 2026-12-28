<?php

namespace HDashboard\Hardware;

use HDashboard\Core\Modules\ModuleManifest;
use HDashboard\Core\Modules\ModuleServiceProvider;
use HDashboard\Hardware\Models\Hardware;
use HDashboard\Hardware\Observers\HardwareAuditObserver;

/**
 * The hardware/IT module (issue #1693, Phase 1: hardware + maintenance + zabbix).
 *
 * Steps 2-3: the module's Livewire views, help content and routes live here and its help
 * sections are contributed through the manifest; no table, PHP class or
 * menu item has moved yet. Each later
 * step adds its contribution to the manifest as it moves (docs/modularization/PLAN.md).
 */
class HardwareServiceProvider extends ModuleServiceProvider
{
    public const NAME = 'hardware';

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            name: self::NAME,
            helpSections: [
                'hardware',
                'hardware-import',
                'maintenance',
                'zabbix-devices',
            ],
        );
    }

    protected function bootModule(): void
    {
        $this->loadModuleViewsFrom(__DIR__.'/../resources/views');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->loadRoutesFrom(__DIR__.'/../routes/api.php');

        // Field-level change tracking (single unified audit source).
        Hardware::observe(HardwareAuditObserver::class);
    }
}
