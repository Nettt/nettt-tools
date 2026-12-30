<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Commands;

use Illuminate\Console\Command;
use Nettt\NetttTools\Exceptions\EnvoyerApiException;
use Nettt\NetttTools\Services\EnvoyerService;
use Nettt\NetttTools\Support\McpKey;

use function Laravel\Prompts\error;
use function Laravel\Prompts\info;
use function Laravel\Prompts\warning;

final class NetttMcpTestCommand extends Command
{
    protected $signature = 'nettt:mcp-test';

    protected $description = 'Check whether your personal key for the Nettt MCP reaches Envoyer (read-only)';

    public function handle(McpKey $mcpKey): int
    {
        if ($mcpKey->isInProjectEnvironmentFile()) {
            warning(McpKey::ENVIRONMENT_VARIABLE.' is in the .env of this project and is ignored there. Remove it: the key belongs in the keychain.');
        }

        try {
            if ($mcpKey->find() === null) {
                error(EnvoyerService::NO_ACCESS);

                return self::FAILURE;
            }

            $projects = (new EnvoyerService($mcpKey))->listProjects();
        } catch (EnvoyerApiException $e) {
            error($e->getMessage());

            return self::FAILURE;
        }

        info(sprintf(
            'The Nettt MCP accepts your personal key (from %s). It reaches %d Envoyer projects.',
            $mcpKey->isFromShell() ? McpKey::ENVIRONMENT_VARIABLE.' in your shell' : 'the macOS keychain',
            count($projects),
        ));

        if ((string) config('nettt-tools.envoyer.token') !== '') {
            $this->line('  ENVOYER_API_TOKEN is no longer used here. You can remove it from the .env of this project.');
        }

        return self::SUCCESS;
    }
}
