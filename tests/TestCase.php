<?php

namespace Teamnovu\Formbuilder\Tests;

use Statamic\Testing\AddonTestCase;
use Teamnovu\Formbuilder\ServiceProvider;
use Teamnovu\Formbuilder\Support\Forms2;

abstract class TestCase extends AddonTestCase
{
    protected string $addonServiceProvider = ServiceProvider::class;

    // Statamic 6.44+ (Forms 2).
    protected function requiresForms2(): void
    {
        if (! Forms2::enabled()) {
            $this->markTestSkipped('Requires Statamic 6.44+ (Forms 2).');
        }
    }

    // Statamic before 6.44.
    protected function requiresLegacyForms(): void
    {
        if (Forms2::enabled()) {
            $this->markTestSkipped('Requires Statamic before 6.44.');
        }
    }
}
