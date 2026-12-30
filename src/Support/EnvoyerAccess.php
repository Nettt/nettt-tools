<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Support;

use Illuminate\Console\Command;
use Nettt\NetttTools\Commands\NetttMcpLoginCommand;
use Nettt\NetttTools\Exceptions\EnvoyerApiException;
use Nettt\NetttTools\Services\EnvoyerService;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\error;
use function Laravel\Prompts\warning;

/**
 * Decides at the start of a command whether it can reach Envoyer, and offers the
 * login when someone is there to do it.
 */
final class EnvoyerAccess
{
    public function __construct(
        private readonly Command $command,
        private readonly bool $canAsk,
    ) {}

    public function ensure(EnvoyerService $envoyer): bool
    {
        try {
            if ($envoyer->isConfigured()) {
                if ($envoyer->usesLegacyToken()) {
                    warning(EnvoyerService::LEGACY_NOTICE);
                }

                return true;
            }

            $problem = EnvoyerService::NO_ACCESS;
        } catch (EnvoyerApiException $e) {
            $problem = $e->getMessage();

            if (! $e->needsLogin()) {
                error($problem);

                return false;
            }
        }

        if (! $this->canAsk) {
            error($problem);

            return false;
        }

        warning($problem);

        return confirm('Log in now? Your browser opens.')
            && $this->command->call(NetttMcpLoginCommand::class) === Command::SUCCESS;
    }
}
