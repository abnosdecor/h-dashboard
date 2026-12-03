<?php

namespace HDashboard\Diseases;

use App\Models\Boundary;
use App\Models\Region;
use App\Models\Unit;
use App\Models\UnitPopulation;
use App\Services\CacheInvalidationServiceInterface;
use HDashboard\Core\Modules\ModuleManifest;
use HDashboard\Core\Modules\ModuleServiceProvider;
use HDashboard\Diseases\Database\Seeders\DiseaseSeeder;
use HDashboard\Diseases\Models\Disease;
use HDashboard\Diseases\Models\DiseaseCase;
use HDashboard\Diseases\Models\DiseaseFieldDef;
use HDashboard\Diseases\Models\Patient;
use Illuminate\Database\Eloquent\Model;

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
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadModuleViewsFrom(__DIR__.'/../resources/views');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->loadRoutesFrom(__DIR__.'/../routes/api.php');
        $this->registerCacheInvalidation();
    }

    /**
     * Issue #1245: every disease-domain write invalidates the map layer.
     * Bulk `DB::table()` updates fire no model event — documented in
     * references/api-endpoints.md as the known limit of this hook.
     * `region_id`, `parent_id` and `is_active` on a Unit change both the scope
     * and the case attribution, so Unit writes bump it too.
     */
    private function registerCacheInvalidation(): void
    {
        $invalidate = function (array $namespaces): void {
            $cache = app(CacheInvalidationServiceInterface::class);
            $cache->batch(function () use ($namespaces, $cache): void {
                foreach ($namespaces as $ns) {
                    $cache->increment($ns);
                }
            });
        };

        $mapNamespaces = ['disease_maps'];

        /** @var list<class-string<Model>> $models */
        $models = [
            Disease::class,
            DiseaseCase::class,
            DiseaseFieldDef::class,
            Patient::class,
            UnitPopulation::class,
            Region::class,
            Boundary::class,
            Unit::class,
        ];

        foreach ($models as $model) {
            $model::created(fn () => $invalidate($mapNamespaces));
            $model::updated(fn () => $invalidate($mapNamespaces));
            $model::deleted(fn () => $invalidate($mapNamespaces));
        }

        // #1761: the disease catalogue is view data for the filter and the new-case
        // picker. Kept out of `$mapNamespaces`: case/patient writes must not
        // invalidate it.
        $catalogNamespaces = ['disease_catalog'];
        Disease::created(fn () => $invalidate($catalogNamespaces));
        Disease::updated(fn () => $invalidate($catalogNamespaces));
        Disease::deleted(fn () => $invalidate($catalogNamespaces));
    }
}
