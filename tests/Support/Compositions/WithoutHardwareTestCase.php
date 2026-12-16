<?php

namespace Tests\Support\Compositions;

/**
 * The application as a deployment WITHOUT the hardware module (issue #1693).
 */
abstract class WithoutHardwareTestCase extends ComposedTestCase
{
    protected function disabledModules(): array
    {
        return ['hardware'];
    }
}
