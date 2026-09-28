<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Tests;

trait ProductionEnvironment
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['env'] = 'production';
        $app['config']->set('nettt-tools.error_reporter.enabled', true);
        $app['config']->set('nettt-tools.error_reporter.fatal_handler', false);
    }
}
