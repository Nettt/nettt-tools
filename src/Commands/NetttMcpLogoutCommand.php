<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Commands;

use Illuminate\Console\Command;
use Nettt\NetttTools\Exceptions\EnvoyerApiException;
use Nettt\NetttTools\Services\McpLogin;
use Nettt\NetttTools\Support\McpKey;

use function Laravel\Prompts\error;
use function Laravel\Prompts\info;
use function Laravel\Prompts\warning;

final class NetttMcpLogoutCommand extends Command
{
    protected $signature = 'nettt:mcp-logout';

    protected $description = 'Log this Mac out of the Nettt MCP, for all projects';

    public function handle(McpLogin $login, McpKey $shellKey): int
    {
        try {
            $isEnded = $login->logOut();
        } catch (EnvoyerApiException $e) {
            error($e->getMessage());
            $this->line('  You are not logged out: the login is still in the keychain. Run the command again later.');

            return self::FAILURE;
        }

        info(match ($isEnded) {
            true => 'You are logged out. The access of this Mac has ended and is removed from the keychain.',
            false => 'You are logged out. The Nettt MCP no longer knew this login; it is removed from the keychain.',
            null => 'This Mac was not logged in.',
        });

        if ($shellKey->isSet()) {
            warning(McpKey::ENVIRONMENT_VARIABLE.' is still set in your shell and keeps giving access. Remove it there as well.');
        }

        return self::SUCCESS;
    }
}
