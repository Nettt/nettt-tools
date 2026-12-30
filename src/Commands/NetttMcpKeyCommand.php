<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Commands;

use Illuminate\Console\Command;
use Nettt\NetttTools\Support\EnvironmentApproval;
use Nettt\NetttTools\Support\McpKey;

use function Laravel\Prompts\error;
use function Laravel\Prompts\info;
use function Laravel\Prompts\password;

final class NetttMcpKeyCommand extends Command
{
    protected $signature = 'nettt:mcp-key';

    protected $description = 'Store your personal key for the Nettt MCP in the macOS keychain, once for all projects on this Mac';

    public function handle(McpKey $mcpKey): int
    {
        if (! EnvironmentApproval::canAsk($this->input->isInteractive())) {
            error('Run this command in a terminal: it asks for the key and hides what you type.');

            return self::FAILURE;
        }

        $key = trim(password(
            label: 'Personal key for the Nettt MCP',
            required: true,
            validate: fn (string $value): ?string => McpKey::isValid(trim($value))
                ? null
                : 'A key starts with nmt_ and has only letters and numbers after that.',
            hint: 'An admin makes it with scope envoyer. What you type or paste stays hidden.',
        ));

        if (! $mcpKey->store($key)) {
            error('The key could not be stored in the macOS keychain.');
            $this->line('  Unlock the keychain and try again. Without a macOS keychain, set '.McpKey::ENVIRONMENT_VARIABLE.' in your shell, never in a .env file.');

            return self::FAILURE;
        }

        info('Key stored in the macOS keychain. It works for every project on this Mac.');

        return $this->call(NetttMcpTestCommand::class);
    }
}
