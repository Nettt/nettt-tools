<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Support;

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Nettt\NetttTools\Exceptions\EnvoyerApiException;
use SensitiveParameter;
use Symfony\Component\Process\Exception\ProcessStartFailedException;

/**
 * The personal key for the Nettt MCP. It lives once per Mac in the login
 * keychain, never in a project. An environment variable of the shell overrides
 * it; the same variable in a project's .env is ignored on purpose.
 */
final class McpKey
{
    public const ENVIRONMENT_VARIABLE = 'NETTT_MCP_KEY';

    public const KEYCHAIN_SERVICE = 'nettt-tools-mcp';

    private const KEYCHAIN_ACCOUNT = 'nettt-tools';

    private const FORMAT = '/^nmt_[A-Za-z0-9]+$/D';

    private const EXIT_NOT_FOUND = 44;

    private const EXIT_NO_SUCH_COMMAND = 127;

    public function __construct(
        private readonly string $keychainService = self::KEYCHAIN_SERVICE,
    ) {}

    public static function isValid(#[SensitiveParameter] string $key): bool
    {
        return preg_match(self::FORMAT, $key) === 1;
    }

    /**
     * A malformed value is stopped here: as a header it could end up in the
     * message of an exception.
     */
    public function find(): ?string
    {
        $key = $this->fromShell() ?? $this->fromKeychain();

        if ($key !== null && ! self::isValid($key)) {
            throw EnvoyerApiException::withMessage(
                'read personal key',
                'The stored value is not a key for the Nettt MCP (it should start with nmt_). Store it again with `php artisan nettt:mcp-key`, or correct '.self::ENVIRONMENT_VARIABLE.' in your shell.',
            );
        }

        return $key;
    }

    public function isFromShell(): bool
    {
        return $this->fromShell() !== null;
    }

    public function isInProjectEnvironmentFile(): bool
    {
        $path = base_path('.env');

        return File::exists($path)
            && preg_match('/^\s*(?:export\s+)?'.self::ENVIRONMENT_VARIABLE.'\s*=/m', File::get($path)) === 1;
    }

    /**
     * The key goes to `security` over stdin: as an argument it would be visible
     * in the process list. The format check keeps it one word in that command.
     */
    public function store(#[SensitiveParameter] string $key): bool
    {
        if (! self::isValid($key)) {
            return false;
        }

        $stored = $this->security(['-i'], sprintf(
            "add-generic-password -U -a %s -s %s -l \"Nettt MCP key (nettt-tools)\" -w %s\n",
            self::KEYCHAIN_ACCOUNT,
            $this->keychainService,
            $key,
        ));

        return $stored?->successful() === true && trim((string) $this->lookUp()?->output()) === $key;
    }

    private function fromShell(): ?string
    {
        $key = trim((string) getenv(self::ENVIRONMENT_VARIABLE));

        return $key === '' || $this->isInProjectEnvironmentFile() ? null : $key;
    }

    /**
     * No item, or no keychain at all (Linux), means no key. Any other failure is
     * reported: a locked keychain must not look like a missing key.
     */
    private function fromKeychain(): ?string
    {
        $result = $this->lookUp();

        if ($result === null) {
            return null;
        }

        if ($result->successful()) {
            $key = trim($result->output());

            return $key === '' ? null : $key;
        }

        if (in_array($result->exitCode(), [self::EXIT_NOT_FOUND, self::EXIT_NO_SUCH_COMMAND], true)) {
            return null;
        }

        throw EnvoyerApiException::withMessage(
            'read personal key',
            "The macOS keychain did not release the personal MCP key (security exit {$result->exitCode()}). Unlock the keychain and try again.",
        );
    }

    private function lookUp(): ?ProcessResult
    {
        return $this->security(['find-generic-password', '-a', self::KEYCHAIN_ACCOUNT, '-s', $this->keychainService, '-w']);
    }

    /**
     * Null when this machine has no `security` command.
     *
     * @param  list<string>  $arguments
     */
    private function security(array $arguments, #[SensitiveParameter] ?string $input = null): ?ProcessResult
    {
        try {
            return Process::timeout(60)->input($input)->run(['security', ...$arguments]);
        } catch (ProcessStartFailedException) {
            return null;
        }
    }
}
