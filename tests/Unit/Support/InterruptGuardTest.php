<?php

declare(strict_types=1);

use Nettt\NetttTools\Support\InterruptGuard;

beforeEach(function () {
    if (! function_exists('pcntl_signal')) {
        $this->markTestSkipped('Requires the pcntl extension.');
    }
});

it('returns the result of the callback', function () {
    expect(InterruptGuard::run(fn () => 'done'))->toBe('done');
});

it('turns Ctrl-C into an exception so finally blocks still run', function () {
    $cleanedUp = false;
    $caught = null;

    try {
        InterruptGuard::run(function () use (&$cleanedUp) {
            try {
                posix_kill(getmypid(), SIGINT);
                usleep(100_000);
            } finally {
                $cleanedUp = true;
            }
        });
    } catch (RuntimeException $exception) {
        $caught = $exception->getMessage();
    }

    expect($caught)->toBe(sprintf('Interrupted (signal %d).', SIGINT))
        ->and($cleanedUp)->toBeTrue();
});

it('restores the previous signal handlers afterwards', function () {
    $previous = fn () => null;
    pcntl_signal(SIGTERM, $previous);

    try {
        InterruptGuard::run(fn () => null);

        expect(pcntl_signal_get_handler(SIGTERM))->toBe($previous);
    } finally {
        pcntl_signal(SIGTERM, SIG_DFL);
    }
});
