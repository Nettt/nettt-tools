<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

/**
 * Real processes against a local server that follows the contract. `security` is a
 * script that keeps the item in a file, so the real keychain is never touched.
 */
beforeEach(function () {
    $this->directory = sys_get_temp_dir().'/nettt-tools-login-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($this->directory);

    $this->env = [
        'PATH' => __DIR__.'/../Fixtures/mcp/bin:'.getenv('PATH'),
        'HOME' => $this->directory,
        'FAKE_KEYCHAIN' => "{$this->directory}/keychain",
        'FAKE_MCP_STATE' => "{$this->directory}/state.json",
        'FAKE_MCP_DELAY_MS' => '300',
    ];

    $probe = stream_socket_server('tcp://127.0.0.1:0');
    $this->port = (int) substr(strrchr(stream_socket_get_name($probe, false), ':'), 1);
    fclose($probe);

    $log = ['file', "{$this->directory}/server.log", 'a'];
    $this->server = proc_open([PHP_BINARY, '-S', "127.0.0.1:{$this->port}", __DIR__.'/../Fixtures/mcp/server.php'], [['pipe', 'r'], $log, $log], $pipes, env_vars: $this->env);

    for ($attempt = 0; $attempt < 100 && ! ($connection = @fsockopen('127.0.0.1', $this->port)); $attempt++) {
        usleep(50_000);
    }

    fclose($connection);
});

afterEach(function () {
    proc_terminate($this->server);
    proc_close($this->server);
    File::deleteDirectory($this->directory);
});

/**
 * Runs all commands at the same time and gives back what each of them printed.
 *
 * @param  list<string>  $commands
 * @return list<array{exitCode: int, output: string}>
 */
function runTogether(object $test, array $commands): array
{
    $processes = [];

    foreach ($commands as $index => $command) {
        $output = ['file', "{$test->directory}/output-{$index}", 'w'];
        $processes[] = proc_open(
            [PHP_BINARY, __DIR__.'/../Fixtures/mcp/artisan.php', (string) $test->port, 'nettt-tools-tests', "{$test->directory}/login.lock", $command, '--no-interaction'],
            [['file', '/dev/null', 'r'], $output, $output],
            $pipes,
            env_vars: $test->env,
        );
    }

    return array_map(fn ($process, int $index): array => [
        'exitCode' => proc_close($process),
        'output' => (string) file_get_contents("{$test->directory}/output-{$index}"),
    ], $processes, array_keys($processes));
}

function mcpState(object $test): array
{
    return json_decode((string) file_get_contents("{$test->directory}/state.json"), true);
}

it('refreshes once when several terminals need it at the same moment', function () {
    file_put_contents("{$this->directory}/state.json", json_encode([
        'issued' => 1, 'codes' => [], 'refresh' => ['refresh-old' => 'access-old'], 'log' => [],
    ]));
    file_put_contents("{$this->directory}/keychain", (time() - 10).':access-old:refresh-old');

    $results = runTogether($this, array_fill(0, 5, 'nettt:mcp-test'));

    foreach ($results as $result) {
        expect($result['output'])->toContain('Kevin (Envoyer)')->and($result['exitCode'])->toBe(0);
    }

    $refreshes = array_filter(mcpState($this)['log'], fn (string $line) => $line === 'POST /oauth/token refresh_token');

    expect($refreshes)->toHaveCount(1)
        ->and(file_get_contents("{$this->directory}/keychain"))->toContain(':access-2.');
})->skipOnWindows();
