<?php

namespace HDashboard\Diseases;

use Database\Seeders\DiseaseSeeder;
use HDashboard\Core\Modules\ModuleManifest;
use HDashboard\Core\Modules\ModuleServiceProvider;

/**
 * The diseases module (issue #1693, Phase 0 pilot).
 *
 * Phase 0a: the module's code still lives in the root app; this provider
 * already owns the module's registrations — its backup tables, its permission,
 * its seeder and its help section — so a deployment without diseases (`HD_MODULE_DISEASES=false`
 * or the package not installed) has none of them. Phase 0b moves the code
 * itself into this package (docs/modularization/PLAN.md).
 */
class DiseasesServiceProvider extends ModuleServiceProvider
{
    public const NAME = 'diseases';

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            name: self::NAME,
            backupTables: [
                'disease_cases',
                'disease_field_defs',
                'diseases',
                'patients',
            ],
            // سامانه ثبت بیماری (Discussion #1160، تصمیم ۱۷)
            permissions: [
                'manage_diseases' => 'مدیریت بیماری‌ها و فیلدها',
            ],
            seeders: [
                DiseaseSeeder::class,
            ],
            helpSections: [
                'disease',
            ],
        );
    }

    protected function bootModule(): void
    {
        $this->loadModuleViewsFrom(__DIR__.'/../resources/views');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->loadRoutesFrom(__DIR__.'/../routes/api.php');
    }
}
