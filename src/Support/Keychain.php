<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Support;

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;
use InvalidArgumentException;
use Nettt\NetttTools\Exceptions\EnvoyerApiException;
use SensitiveParameter;
use Symfony\Component\Process\Exception\ProcessStartFailedException;

/**
 * One item in the macOS login keychain, shared by all projects on this Mac.
 */
final class Keychain
{
    public const SERVICE = 'nettt-tools-login';

    private const ACCOUNT = 'nettt-tools';

    /**
     * What a value may consist of, so it stays one word in the command below.
     */
    private const SAFE_VALUE = '/^[A-Za-z0-9\-._~+\/=:]+$/D';

    /**
     * `security -i` cuts a line off at 4096 bytes, stores the first part and
     * tries to run the rest as a command.
     */
    private const MAX_LINE_LENGTH = 4000;

    private const EXIT_NOT_FOUND = 44;

    private const EXIT_NO_SUCH_COMMAND = 127;

    public function __construct(
        private readonly string $service = self::SERVICE,
    ) {}

    /**
     * No item, or no keychain at all (Linux), is null. Any other failure is
     * reported: a locked keychain must not look like "not logged in".
     */
    public function read(): ?string
    {
        $result = $this->security(['find-generic-password', '-a', self::ACCOUNT, '-s', $this->service, '-w']);

        if ($result === null || $result->exitCode() === self::EXIT_NOT_FOUND) {
            return null;
        }

        if (! $result->successful()) {
            throw self::failure('read your login', $result);
        }

        $value = trim($result->output());

        return $value === '' ? null : $value;
    }

    /**
     * The value goes to `security` over stdin: as an argument it would be visible
     * in the process list. It counts as stored only when it can be read back.
     */
    public function write(#[SensitiveParameter] string $value): void
    {
        $line = sprintf(
            "add-generic-password -U -a %s -s %s -l \"Nettt MCP login (nettt-tools)\" -w %s\n",
            self::ACCOUNT,
            $this->service,
            $value,
        );

        if (preg_match(self::SAFE_VALUE, $value) !== 1 || strlen($line) > self::MAX_LINE_LENGTH) {
            throw new InvalidArgumentException('This value does not fit in the keychain command.');
        }

        $result = $this->security(['-i'], $line);

        if ($result?->successful() !== true || $this->read() !== $value) {
            throw self::failure('store your login', $result);
        }
    }

    public function delete(): void
    {
        $result = $this->security(['delete-generic-password', '-a', self::ACCOUNT, '-s', $this->service]);

        if ($result !== null && ! $result->successful() && $result->exitCode() !== self::EXIT_NOT_FOUND) {
            throw self::failure('remove your login', $result);
        }
    }

    public function isAvailable(): bool
    {
        return $this->security(['default-keychain']) !== null;
    }

    /**
     * Null when this machine has no `security` command.
     *
     * @param  list<string>  $arguments
     */
    private function security(array $arguments, #[SensitiveParameter] ?string $input = null): ?ProcessResult
    {
        try {
            $result = Process::timeout(60)->input($input)->run(['security', ...$arguments]);
        } catch (ProcessStartFailedException) {
            return null;
        } catch (ProcessTimedOutException) {
            throw EnvoyerApiException::withMessage('reach the macOS keychain', 'it did not answer within a minute. Unlock the keychain and try again.');
        }

        return $result->exitCode() === self::EXIT_NO_SUCH_COMMAND ? null : $result;
    }

    /**
     * Never with the output of `security`, which can repeat what it was given.
     */
    private static function failure(string $action, ?ProcessResult $result): EnvoyerApiException
    {
        $exitCode = $result === null ? 'not found' : "exit {$result->exitCode()}";

        return EnvoyerApiException::withMessage($action, "the macOS keychain refused it (security {$exitCode}). Unlock the keychain and try again.");
    }
}
