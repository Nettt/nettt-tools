<?php

declare(strict_types=1);

use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Nettt\NetttTools\Exceptions\EnvoyerApiException;
use Nettt\NetttTools\Support\Keychain;

it('reads the item of this package', function () {
    Process::fake(['*' => Process::result("the-value\n")]);

    expect((new Keychain)->read())->toBe('the-value');

    Process::assertRan(fn (PendingProcess $process) => $process->command === [
        'security', 'find-generic-password', '-a', 'nettt-tools', '-s', 'nettt-tools-login', '-w',
    ]);
});

it('has nothing without an item or without a keychain', function (int $exitCode) {
    Process::fake(['*' => Process::result(exitCode: $exitCode)]);

    expect((new Keychain)->read())->toBeNull();
})->with([44, 127]);

it('reports a locked keychain instead of a missing login', function () {
    Process::fake(['*' => Process::result(exitCode: 36)]);

    (new Keychain)->read();
})->throws(EnvoyerApiException::class, 'security exit 36');

it('stores a value over stdin, never as a process argument', function () {
    Process::fake(['*' => Process::result('new-value')]);

    (new Keychain)->write('new-value');

    Process::assertRan(fn (PendingProcess $process) => $process->command === ['security', '-i']
        && str_contains((string) $process->input, '-s nettt-tools-login ')
        && str_ends_with((string) $process->input, " -w new-value\n"));
    Process::assertDidntRun(fn (PendingProcess $process) => str_contains(implode(' ', (array) $process->command), 'new-value'));
});

it('only counts a value as stored when the keychain gives it back', function () {
    Process::fake(['*' => Process::result('old-value')]);

    try {
        (new Keychain)->write('new-value');
        $this->fail('Expected an exception.');
    } catch (EnvoyerApiException $e) {
        expect($e->getMessage())->toContain('store your login')->not->toContain('new-value')->not->toContain('old-value');
    }
});

it('refuses a value that is not one word or that security would cut off', function (string $value) {
    Process::fake();

    expect(fn () => (new Keychain)->write($value))->toThrow(InvalidArgumentException::class);
    Process::assertNothingRan();
})->with(['', "a\ndelete-keychain", 'a -A', "a\n", '"a"', 'too long' => [str_repeat('a', 4000)]]);

it('removes the item, also when it is gone already', function (int $exitCode) {
    Process::fake(['*' => Process::result(exitCode: $exitCode)]);

    (new Keychain)->delete();

    Process::assertRan(fn (PendingProcess $process) => $process->command === [
        'security', 'delete-generic-password', '-a', 'nettt-tools', '-s', 'nettt-tools-login',
    ]);
})->with([0, 44]);

it('says when the item could not be removed', function () {
    Process::fake(['*' => Process::result(exitCode: 36)]);

    (new Keychain)->delete();
})->throws(EnvoyerApiException::class, 'remove your login');
