<?php

namespace HDashboard\Core\Modules;

use Illuminate\Database\Seeder;
use InvalidArgumentException;

/**
 * What one module contributes to the shared registries (issue #1693).
 *
 * Phase 0 carries the contributions core reads by name: the backup tables the
 * module owns, the permissions it seeds, its reference-data seeders and its help sections. Further contribution kinds
 * (menu sections, unit-deletion impact, cache namespaces) are added as their
 * consumers are made composable — see docs/modularization/PLAN.md (D12).
 */
final class ModuleManifest
{
    /**
     * @param  string  $name  module key, also the `config('modules.<name>')` gate
     * @param  list<string>  $backupTables  business tables the in-app backup covers
     * @param  array<string, string>  $permissions  permission name => Persian label
     * @param  list<class-string<Seeder>>  $seeders  reference-data seeders `DatabaseSeeder` runs
     * @param  list<string>  $helpSections  in-app help sections; each needs a `components.help.content.<section>` view the module ships
     */
    public function __construct(
        public readonly string $name,
        public readonly array $backupTables = [],
        public readonly array $permissions = [],
        public readonly array $seeders = [],
        public readonly array $helpSections = [],
    ) {
        if (preg_match('/^[a-z][a-z0-9_]*$/', $name) !== 1) {
            throw new InvalidArgumentException("Invalid module name [{$name}].");
        }
    }
}
