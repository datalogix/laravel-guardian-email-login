<?php

namespace Datalogix\GuardianMagicLink\Tests;

use Datalogix\GuardianMagicLink\MagicLinkServiceProvider;
use Datalogix\GuardianPluginKit\Testing\TestCase as GuardianTestCase;

/**
 * Guardian's own test case, with the plugin installed.
 */
abstract class TestCase extends GuardianTestCase
{
    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), MagicLinkServiceProvider::class];
    }

    protected function getEnvironmentSetUp($app): void
    {
        if ($this->usesFixtureViews()) {
            $app['view']->prependNamespace('guardian', __DIR__.'/Fixtures/views/guardian');
        }

        parent::getEnvironmentSetUp($app);
    }
}
