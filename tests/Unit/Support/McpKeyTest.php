<?php

declare(strict_types=1);

use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Nettt\NetttTools\Exceptions\EnvoyerApiException;
use Nettt\NetttTools\Support\McpKey;

beforeEach(function () {
    $this->originalBasePath = base_path();
    $this->basePath = sys_get_temp_dir().'/nettt-tools-mcp-key-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($this->basePath);
    app()->setBasePath($this->basePath);
});

afterEach(function () {
    app()->setBasePath($this->originalBasePath);
    File::deleteDirectory($this->basePath);
});

it('reads the key from the keychain', function () {
    Process::fake(['*' => Process::result("nmt_abc\n")]);

    expect((new McpKey)->find())->toBe('nmt_abc');

    Process::assertRan(fn (PendingProcess $process) => $process->command === [
        'security', 'find-generic-password', '-a', 'nettt-tools', '-s', 'nettt-tools-mcp', '-w',
    ]);
});

it('has no key without an item or without a keychain', function (int $exitCode) {
    Process::fake(['*' => Process::result(exitCode: $exitCode)]);

    expect((new McpKey)->find())->toBeNull();
})->with([44, 127]);

it('reports a locked keychain instead of a missing key', function () {
    Process::fake(['*' => Process::result(exitCode: 36)]);

    (new McpKey)->find();
})->throws(EnvoyerApiException::class, 'security exit 36');

it('lets a shell variable override the keychain', function () {
    Process::fake();
    putenv('NETTT_MCP_KEY=nmt_shell');

    expect((new McpKey)->find())->toBe('nmt_shell')
        ->and((new McpKey)->isFromShell())->toBeTrue();
    Process::assertNothingRan();
});

it('ignores the variable when it comes from the .env of a project', function (string $line) {
    Process::fake(['*' => Process::result('nmt_keychain')]);
    File::put($this->basePath.'/.env', "APP_NAME=x\n{$line}\n");
    putenv('NETTT_MCP_KEY=nmt_project');

    expect((new McpKey)->find())->toBe('nmt_keychain')
        ->and((new McpKey)->isInProjectEnvironmentFile())->toBeTrue();
})->with(['NETTT_MCP_KEY=nmt_project', 'export NETTT_MCP_KEY = nmt_project']);

it('stores the key over stdin, never as a process argument', function () {
    Process::fake(['*' => Process::result('nmt_new')]);

    expect((new McpKey)->store('nmt_new'))->toBeTrue();

    Process::assertRan(fn (PendingProcess $process) => $process->command === ['security', '-i']
        && str_contains((string) $process->input, '-s nettt-tools-mcp ')
        && str_ends_with((string) $process->input, " -w nmt_new\n"));
    Process::assertDidntRun(fn (PendingProcess $process) => str_contains(implode(' ', (array) $process->command), 'nmt_new'));
});

it('only reports success when the keychain gives the same key back', function () {
    Process::fake(['*' => Process::result('nmt_old')]);

    expect((new McpKey)->store('nmt_new'))->toBeFalse();
});

it('refuses anything that is not a key, so nothing else reaches security', function (string $value) {
    Process::fake();

    expect((new McpKey)->store($value))->toBeFalse();
    Process::assertNothingRan();
})->with(['', 'abc', 'nmt_', "nmt_a\ndelete-keychain", 'nmt_a -A', "nmt_a\n"]);

it('never passes on or shows a malformed key', function () {
    Process::fake();
    putenv("NETTT_MCP_KEY=nmt_abc\ndef");

    try {
        (new McpKey)->find();
        $this->fail('Expected an exception.');
    } catch (EnvoyerApiException $e) {
        expect($e->getMessage())->toContain('not a key')->not->toContain('nmt_abc');
    }
});
