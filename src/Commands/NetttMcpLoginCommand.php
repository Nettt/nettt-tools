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

final class NetttMcpLoginCommand extends Command
{
    protected $signature = 'nettt:mcp-login';

    protected $description = 'Log in to the Nettt MCP with your browser, once for all projects on this Mac';

    public function handle(McpLogin $login): int
    {
        try {
            if ($login->usesShellKey()) {
                error(McpKey::ENVIRONMENT_VARIABLE.' is set in your shell and goes before a login. Remove it there, open a new terminal and run this command again.');

                return self::FAILURE;
            }

            $isPreviousLoginGone = $login->logIn(
                onWaiting: function (): void {
                    info('Your browser opens. Log in there and click "Geef deze Mac toegang tot Envoyer".');
                    $this->line('  Waiting for the browser, at most 5 minutes. Stop with Ctrl-C.');
                },
                onForeignCallback: fn () => warning('The browser brought an answer that does not belong to this login. It is ignored. Use the page that was opened last.'),
            );
        } catch (EnvoyerApiException $e) {
            error($e->getMessage());

            return self::FAILURE;
        }

        info('You are logged in. It works for every project on this Mac, and there is nothing to copy.');

        if (! $isPreviousLoginGone) {
            warning('The previous login of this Mac could not be ended at the Nettt MCP. It is no longer used here; an admin can revoke it.');
        }

        return $this->call(NetttMcpTestCommand::class);
    }
}
