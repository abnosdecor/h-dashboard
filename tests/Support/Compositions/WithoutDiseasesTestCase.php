<?php

namespace Tests\Support\Compositions;

/**
 * The application as a deployment WITHOUT the diseases module (issue #1693).
 */
abstract class WithoutDiseasesTestCase extends ComposedTestCase
{
    protected function disabledModules(): array
    {
        return ['diseases'];
    }
}
