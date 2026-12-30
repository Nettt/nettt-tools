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

    /**
     * vm06's IPv4 address, not vm06.nettt.nl: the hostname has an AAAA record,
     * Envoyer then connects over IPv6, and vm06 only allows SSH over IPv4.
     */
    public const SERVER_HOST = '78.41.77.212';

    private const SERVER_HOSTNAME = 'vm06.nettt.nl';

    public const SERVER_PORT = 22222;

    public const SERVER_CONNECT_AS = 'nettt';

    public const COMPOSER_PATH = 'composer';

    public const PHP_PATH = 'php';

    /**
     * An empty PHP path often makes Envoyer report "connection failed".
     */
    public static function hasPhpPath(array $server): bool
    {
        return trim((string) ($server['php_path'] ?? '')) !== '';
    }

    /**
     * The host of an existing server is never changed silently, only pointed out.
     */
    public static function hostNotice(array $server): ?string
    {
        if (strtolower(trim((string) ($server['ip_address'] ?? ''))) !== self::SERVER_HOSTNAME) {
            return null;
        }

        return sprintf(
            'This server is in Envoyer as %s. Envoyer can then connect over IPv6, which vm06 blocks for SSH, and deploys fail with "No route to host". The host stays as it is: change it in Envoyer to the IPv4 address %s.',
            self::SERVER_HOSTNAME,
            self::SERVER_HOST,
        );
    }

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
