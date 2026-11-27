<?php

namespace HDashboard\Core\Modules;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Seeder;
use LogicException;

/**
 * The modules this deployment is composed of (issue #1693).
 *
 * Every package's provider registers its {@see ModuleManifest} here during
 * `register()` — only when the package is installed AND enabled — so anything
 * resolved later (backup registry, seeders, menus) sees the final composition.
 * A module that is absent is simply not in the registry.
 */
class ModuleRegistry
{
    /**
     * @var array<string, ModuleManifest>
     */
    private array $modules = [];

    /**
     * Bind the registry as a singleton exactly once. Called by the core
     * provider and by every module provider, because package providers are
     * not guaranteed to register after core's.
     */
    public static function bindInto(Application $app): void
    {
        if (! $app->bound(self::class)) {
            $app->singleton(self::class);
        }
    }

    /**
     * Is the module enabled by this deployment's configuration? A package that
     * is installed but disabled registers nothing (PLAN.md, D6).
     */
    public static function enabledInConfig(string $name): bool
    {
        return (bool) config('modules.'.$name, true);
    }

    public function register(ModuleManifest $manifest): void
    {
        if (isset($this->modules[$manifest->name])) {
            throw new LogicException("Module [{$manifest->name}] is already registered.");
        }

        foreach ($this->modules as $other) {
            $shared = array_intersect($other->backupTables, $manifest->backupTables);

            if ($shared !== []) {
                throw new LogicException(
                    "Module [{$manifest->name}] registers backup tables already owned by [{$other->name}]: "
                    .implode(', ', $shared)
                );
            }
        }

        $this->modules[$manifest->name] = $manifest;
    }

    public function has(string $name): bool
    {
        return isset($this->modules[$name]);
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->modules);
    }

    /**
     * The union of every registered module's backup tables, sorted — a
     * stable declaration order for the backup registry.
     *
     * @return list<string>
     */
    public function backupTables(): array
    {
        $tables = [];

        foreach ($this->modules as $manifest) {
            foreach ($manifest->backupTables as $table) {
                $tables[] = $table;
            }
        }

        $tables = array_values(array_unique($tables));
        sort($tables);

        return $tables;
    }

    /**
     * Every registered module's permissions, name => label.
     *
     * @return array<string, string>
     */
    public function permissions(): array
    {
        $permissions = [];

        foreach ($this->modules as $manifest) {
            $permissions += $manifest->permissions;
        }

        return $permissions;
    }

    /**
     * Every registered module's reference-data seeders, in registration order.
     *
     * @return list<class-string<Seeder>>
     */
    public function seeders(): array
    {
        $seeders = [];

        foreach ($this->modules as $manifest) {
            foreach ($manifest->seeders as $seeder) {
                $seeders[] = $seeder;
            }
        }

        return $seeders;
    }

    /**
     * Every registered module's help sections, in registration order.
     *
     * @return list<string>
     */
    public function helpSections(): array
    {
        $sections = [];

        foreach ($this->modules as $manifest) {
            foreach ($manifest->helpSections as $section) {
                $sections[] = $section;
            }
        }

        return $sections;
    }
}
