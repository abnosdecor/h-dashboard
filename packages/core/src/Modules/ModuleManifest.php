<?php

namespace HDashboard\Core\Modules;

use InvalidArgumentException;

/**
 * What one module contributes to the shared registries (issue #1693).
 *
 * Phase 0 carries the two contributions core reads by name: the backup tables
 * the module owns and the permissions it seeds. Further contribution kinds
 * (menu sections, unit-deletion impact, cache namespaces) are added as their
 * consumers are made composable — see docs/modularization/PLAN.md (D12).
 */
final class ModuleManifest
{
    /**
     * @param  string  $name  module key, also the `config('modules.<name>')` gate
     * @param  list<string>  $backupTables  business tables the in-app backup covers
     * @param  array<string, string>  $permissions  permission name => Persian label
     */
    public function __construct(
        public readonly string $name,
        public readonly array $backupTables = [],
        public readonly array $permissions = [],
    ) {
        if (preg_match('/^[a-z][a-z0-9_]*$/', $name) !== 1) {
            throw new InvalidArgumentException("Invalid module name [{$name}].");
        }
    }
}
