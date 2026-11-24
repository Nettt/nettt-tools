<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Support;

use Closure;
use RuntimeException;

/**
 * Turns Ctrl-C (SIGINT), SIGTERM and SIGHUP into an exception while the
 * callback runs. Without it PHP exits on the spot and skips every `finally`
 * block, which left database dumps behind. The previous handlers are restored
 * afterwards. Without the pcntl extension the callback simply runs.
 */
final class InterruptGuard
{
    /**
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public static function run(Closure $callback): mixed
    {
        if (! function_exists('pcntl_signal') || ! function_exists('pcntl_async_signals')) {
            return $callback();
        }

        $signals = [SIGINT, SIGTERM, SIGHUP];
        $previousHandlers = [];
        $previousAsync = pcntl_async_signals(true);

        foreach ($signals as $signal) {
            $previousHandlers[$signal] = pcntl_signal_get_handler($signal);

            pcntl_signal($signal, function (int $signal): never {
                throw new RuntimeException(sprintf('Interrupted (signal %d).', $signal));
            });
        }

        try {
            return $callback();
        } finally {
            foreach ($previousHandlers as $signal => $handler) {
                pcntl_signal($signal, $handler);
            }

            pcntl_async_signals($previousAsync);
        }
    }
}
