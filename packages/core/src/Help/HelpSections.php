<?php

namespace HDashboard\Core\Help;

use HDashboard\Core\Modules\ModuleManifest;
use HDashboard\Core\Modules\ModuleRegistry;
use LogicException;

/**
 * The in-app help sections of this deployment (#1535, issue #1693).
 *
 * Core sections are listed in `config/help.php`; an optional module contributes
 * its own through its {@see ModuleManifest}, so a
 * deployment without the module neither lists the section nor tries to
 * `@include` a content view the module would have shipped.
 */
final class HelpSections
{
    /**
     * @return list<string>
     */
    public static function all(): array
    {
        /** @var list<string> $core */
        $core = config('help.sections', []);
        $modules = app(ModuleRegistry::class)->helpSections();

        $shared = array_intersect($core, $modules);

        if ($shared !== []) {
            throw new LogicException('Help sections registered by both core and a module: '.implode(', ', $shared));
        }

        return array_values(array_unique([...$core, ...$modules]));
    }
}
