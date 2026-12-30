<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Support;

/**
 * How a vm06 site is set up in Envoyer.
 */
final class Vm06EnvoyerSetup
{
    public const PROJECT_TYPE = 'laravel-5';

    public const RETAIN_DEPLOYMENTS = 4;

    public const SERVER_NAME = 'VM06';

    public const SERVER_HOST = 'vm06.nettt.nl';

    public const SERVER_PORT = 22222;

    public const SERVER_CONNECT_AS = 'nettt';

    public const COMPOSER_PATH = 'composer';

    /**
     * @return list<array{name: string, script: string, action_id: int, timing: string}>
     */
    public static function deploymentHooks(): array
    {
        return [
            [
                'name' => 'Bash deploy',
                'script' => "cd {{ release }}\n\nphp artisan nettt:start --deploy",
                'action_id' => 2,
                'timing' => 'after',
            ],
            [
                'name' => 'Invalidate and warm cache',
                'script' => "cd {{ release }}\n\nphp artisan nettt:start --optimize",
                'action_id' => 4,
                'timing' => 'after',
            ],
        ];
    }
}
