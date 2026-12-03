<?php

namespace Tests\Support;

use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;

/**
 * The source roots the static guard tests scan (issue #1693).
 *
 * Once a domain moves into `packages/<module>/`, a guard that only walks
 * `app/` and `resources/views` would silently stop checking it. Every guard
 * that scans "all the code" asks this class for its roots instead, so a moved
 * file stays under the same guard. Core roots come first; package roots are
 * sorted for a stable order. Test fixtures (`packages/<p>/tests`) are not
 * application code and are never included.
 */
final class SourceRoots
{
    /**
     * PHP class roots: `app/` plus every package's `src/`.
     *
     * @return list<string>
     */
    public static function phpRoots(): array
    {
        return [base_path('app'), ...self::packageDirectories('src')];
    }

    /**
     * Blade view roots: `resources/views` plus every package's `resources/views`.
     *
     * @return list<string>
     */
    public static function viewRoots(): array
    {
        return [resource_path('views'), ...self::packageDirectories('resources/views')];
    }

    /**
     * Livewire single-file component roots.
     *
     * @return list<string>
     */
    public static function livewireRoots(): array
    {
        return [resource_path('views/livewire'), ...self::packageDirectories('resources/views/livewire')];
    }

    /**
     * Migration roots: `database/migrations` plus every package's `database/migrations`.
     *
     * @return list<string>
     */
    public static function migrationRoots(): array
    {
        return [database_path('migrations'), ...self::packageDirectories('database/migrations')];
    }

    /**
     * Every migration file across core and packages.
     *
     * @return list<string>
     */
    public static function migrationFiles(): array
    {
        $files = [];

        foreach (self::migrationRoots() as $root) {
            foreach (glob($root.'/*.php') ?: [] as $file) {
                $files[] = $file;
            }
        }

        return $files;
    }

    /**
     * Every file under the given roots, like `File::allFiles()` per root.
     *
     * @param  list<string>  $roots
     * @return list<SplFileInfo>
     */
    public static function allFiles(array $roots): array
    {
        $files = [];

        foreach ($roots as $root) {
            foreach (File::allFiles($root) as $file) {
                $files[] = $file;
            }
        }

        return $files;
    }

    /**
     * @return list<string>
     */
    private static function packageDirectories(string $relative): array
    {
        $directories = glob(base_path('packages/*/'.$relative), GLOB_ONLYDIR) ?: [];
        sort($directories);

        return array_values($directories);
    }
}
