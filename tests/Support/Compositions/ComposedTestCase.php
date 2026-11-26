<?php

namespace Tests\Support\Compositions;

use Illuminate\Foundation\Application;
use Tests\TestCase;

/**
 * Boots the application with some optional modules switched off (issue #1693).
 *
 * The module gate is read from `config/modules.php` while providers register,
 * so the flag has to be in the environment BEFORE the application is created —
 * flipping config inside a test would be too late. The env is restored after
 * every test so the next test boots the full composition again.
 */
abstract class ComposedTestCase extends TestCase
{
    /**
     * Module names to disable for every test of the subclass.
     *
     * @return list<string>
     */
    abstract protected function disabledModules(): array;

    public function createApplication(): Application
    {
        foreach ($this->disabledModules() as $module) {
            self::setEnv(self::envKey($module), 'false');
        }

        return parent::createApplication();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        foreach ($this->disabledModules() as $module) {
            self::setEnv(self::envKey($module), null);
        }
    }

    private static function envKey(string $module): string
    {
        return 'HD_MODULE_'.strtoupper($module);
    }

    private static function setEnv(string $key, ?string $value): void
    {
        if ($value === null) {
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);

            return;
        }

        putenv("{$key}={$value}");
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }
}
