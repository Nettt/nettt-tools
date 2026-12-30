<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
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

it('reads the key from the shell', function () {
    expect((new McpKey)->find())->toBeNull();

    putenv('NETTT_MCP_KEY=nmt_shell');

    expect((new McpKey)->find())->toBe('nmt_shell')
        ->and((new McpKey)->isSet())->toBeTrue();
});

it('ignores the variable when it comes from the .env of a project', function (string $line) {
    File::put($this->basePath.'/.env', "APP_NAME=x\n{$line}\n");
    putenv('NETTT_MCP_KEY=nmt_project');

    expect((new McpKey)->find())->toBeNull()
        ->and((new McpKey)->isSet())->toBeFalse()
        ->and((new McpKey)->isInProjectEnvironmentFile())->toBeTrue();
})->with(['NETTT_MCP_KEY=nmt_project', 'export NETTT_MCP_KEY = nmt_project']);

it('never passes on or shows a malformed key', function (string $value) {
    putenv("NETTT_MCP_KEY={$value}");

    try {
        (new McpKey)->find();
        $this->fail('Expected an exception.');
    } catch (EnvoyerApiException $e) {
        expect($e->getMessage())->toContain('not a key')->not->toContain($value);
    }
})->with(["nmt_abc\ndef", 'abcdef', 'nmt_a -A']);
