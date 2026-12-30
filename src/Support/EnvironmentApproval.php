<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Support;

use Illuminate\Console\Command;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\error;
use function Laravel\Prompts\info;
use function Laravel\Prompts\warning;

/**
 * Shows the key names a write to the Envoyer environment touches and decides
 * whether it goes ahead.
 */
final class EnvironmentApproval
{
    public function __construct(
        private readonly Command $command,
        private readonly bool $canAsk,
    ) {}

    public function __invoke(EnvironmentChange $change): bool
    {
        info('Envoyer environment, keys that change:');

        foreach (['Added' => $change->added, 'Changed' => $change->changed, 'Removed' => $change->removed] as $label => $names) {
            $this->command->line("  {$label}: ".($names === [] ? '-' : implode(', ', $names)));
        }

        foreach ($change->warnings as $warning) {
            warning($warning);
        }

        if ($this->canAsk) {
            return confirm('Write these keys to the environment in Envoyer?', default: ! $change->needsPerson());
        }

        if (! $change->needsPerson()) {
            return true;
        }

        error('Stopped: this changes APP_KEY or removes keys, and nobody is here to confirm that. Nothing was written. Run the command in a terminal, without --force.');

        return false;
    }

    /**
     * The same test Laravel Prompts uses. Without a terminal a prompt silently
     * returns its default, which is not an approval.
     */
    public static function canAsk(bool $isInteractive): bool
    {
        return $isInteractive && (app()->runningUnitTests() || (defined('STDIN') && stream_isatty(STDIN)));
    }
}
