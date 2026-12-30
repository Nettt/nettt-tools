<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Commands;

use Illuminate\Console\Command;
use Nettt\NetttTools\Exceptions\EnvoyerApiException;
use Nettt\NetttTools\Services\EnvoyerService;
use Nettt\NetttTools\Services\McpClient;
use Nettt\NetttTools\Services\McpLogin;
use Nettt\NetttTools\Support\McpKey;

use function Laravel\Prompts\error;
use function Laravel\Prompts\info;
use function Laravel\Prompts\warning;

final class NetttMcpTestCommand extends Command
{
    protected $signature = 'nettt:mcp-test';

    protected $description = 'Check whether this Mac is logged in to the Nettt MCP and reaches Envoyer (read-only)';

    public function handle(McpKey $shellKey, McpLogin $login, McpClient $client): int
    {
        if ($shellKey->isInProjectEnvironmentFile()) {
            warning(McpKey::ENVIRONMENT_VARIABLE.' is in the .env of this project and is ignored there. Remove it.');
        }

        try {
            $envoyer = new EnvoyerService($login, $client);

            if (! $envoyer->isConfigured()) {
                error(EnvoyerService::NO_ACCESS);

                return self::FAILURE;
            }

            $projectCount = count($envoyer->listProjects());

            info(sprintf(
                'The Nettt MCP knows you as %s (%s). You reach %d Envoyer projects.',
                $client->accountName(),
                $login->usesShellKey() ? McpKey::ENVIRONMENT_VARIABLE.' in your shell' : 'login of this Mac',
                $projectCount,
            ));
        } catch (EnvoyerApiException $e) {
            error($e->getMessage());

            return self::FAILURE;
        }

        if ((string) config('nettt-tools.envoyer.token') !== '') {
            $this->line('  ENVOYER_API_TOKEN is no longer used here. You can remove it from the .env of this project.');
        }

        return self::SUCCESS;
    }
}
