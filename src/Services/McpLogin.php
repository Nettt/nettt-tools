<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Services;

use Closure;
use InvalidArgumentException;
use Nettt\NetttTools\Exceptions\EnvoyerApiException;
use Nettt\NetttTools\Support\Browser;
use Nettt\NetttTools\Support\Keychain;
use Nettt\NetttTools\Support\LoginCallbackServer;
use Nettt\NetttTools\Support\LoginLock;
use Nettt\NetttTools\Support\McpKey;
use Nettt\NetttTools\Support\McpTokens;
use SensitiveParameter;

/**
 * The access of this Mac to the Nettt MCP: one login in the browser, kept in the
 * keychain and refreshed when needed. A key in the shell goes first.
 */
final class McpLogin
{
    /**
     * Set after a refresh by this process. A 401 on such a token means that its
     * owner may not use Envoyer; refreshing again would not help.
     */
    private ?string $refreshedAccessToken = null;

    public function __construct(
        private readonly McpKey $shellKey,
        private readonly Keychain $keychain,
        private readonly LoginLock $lock,
        private readonly McpOAuth $oauth,
        private readonly Browser $browser,
        private readonly int $browserTimeoutSeconds = 300,
    ) {}

    public function usesShellKey(): bool
    {
        return $this->shellKey->isSet();
    }

    /**
     * What goes into the Authorization header, or null when this Mac is not
     * logged in. Read from the keychain every time, because another terminal may
     * have refreshed it.
     */
    public function accessToken(): ?string
    {
        $key = $this->shellKey->find();

        if ($key !== null) {
            return $key;
        }

        $tokens = $this->storedTokens();

        return $tokens?->needsRefresh() === true
            ? $this->replaceRefusedToken($tokens->accessToken)
            : $tokens?->accessToken;
    }

    /**
     * A working token instead of one that is refused or about to expire.
     */
    public function replaceRefusedToken(#[SensitiveParameter] string $accessToken): string
    {
        return $this->lock->run(function () use ($accessToken): string {
            $stored = $this->storedTokens() ?? throw EnvoyerApiException::loginRequired('use your login', 'this Mac was logged out in the meantime.');

            if ($stored->accessToken !== $accessToken && ! $stored->needsRefresh()) {
                return $stored->accessToken;
            }

            if ($stored->accessToken === $this->refreshedAccessToken && ! $stored->needsRefresh()) {
                throw self::refused();
            }

            return $this->refresh($stored)->accessToken;
        });
    }

    public static function refused(): EnvoyerApiException
    {
        return EnvoyerApiException::loginRequired('use your login', 'the Nettt MCP refuses it. It has expired or was revoked, or you may not use Envoyer.');
    }

    /**
     * Returns whether an earlier login of this Mac is gone at the MCP as well.
     * That one keeps working until the new one is stored, so cancelling in the
     * browser costs nothing.
     *
     * @param  Closure(): void  $onWaiting
     * @param  Closure(): void  $onForeignCallback
     */
    public function logIn(Closure $onWaiting, Closure $onForeignCallback): bool
    {
        if (! $this->keychain->isAvailable()) {
            throw EnvoyerApiException::withMessage('log in', 'this machine has no macOS keychain to keep the login in. Ask an admin for a key and set '.McpKey::ENVIRONMENT_VARIABLE.' in your shell, never in a .env file.');
        }

        $this->keychain->read();

        $tokens = $this->askBrowser($onWaiting, $onForeignCallback);

        return $this->lock->run(function () use ($tokens): bool {
            $previous = $this->storedTokens(ignoreUnreadable: true);

            try {
                $this->store($tokens);
            } catch (EnvoyerApiException $e) {
                $this->endUnstored($tokens);

                throw $e;
            }

            return $previous === null || $this->endUnstored($previous);
        });
    }

    /**
     * Null when this Mac was not logged in, false when the MCP no longer knew the
     * login. When the MCP cannot be reached the login stays, so it can be ended
     * later.
     */
    public function logOut(): ?bool
    {
        if ($this->keychain->read() === null) {
            return null;
        }

        return $this->lock->run(function (): ?bool {
            if ($this->keychain->read() === null) {
                return null;
            }

            $tokens = $this->storedTokens(ignoreUnreadable: true);
            $isEnded = $tokens !== null && $this->end($tokens, isStored: true);
            $this->keychain->delete();

            return $isEnded;
        });
    }

    private function askBrowser(Closure $onWaiting, Closure $onForeignCallback): McpTokens
    {
        $state = McpOAuth::randomValue();
        $codeVerifier = McpOAuth::randomValue();
        $server = new LoginCallbackServer;

        try {
            $redirectUri = $server->redirectUri();

            if (! $this->browser->open(McpOAuth::authorizeUrl($redirectUri, $state, $codeVerifier))) {
                throw EnvoyerApiException::withMessage('log in', 'no browser could be opened. Run the command in a terminal on your own Mac. For a machine without a browser an admin makes a key for '.McpKey::ENVIRONMENT_VARIABLE.' in the shell.');
            }

            $onWaiting();
            $callback = $server->waitForCallback($state, $this->browserTimeoutSeconds, $onForeignCallback);
        } finally {
            $server->close();
        }

        return $this->oauth->exchange(self::codeFrom($callback), $codeVerifier, $redirectUri);
    }

    /**
     * @param  array<string, string>|null  $callback
     */
    private static function codeFrom(#[SensitiveParameter] ?array $callback): string
    {
        return $callback['code'] ?? throw EnvoyerApiException::withMessage('log in', match (true) {
            $callback === null => 'the login was not completed in time. Nothing was changed. Run the command again when you are ready.',
            ($callback['error'] ?? null) === 'access_denied' => 'no access was given. You cancelled it in the browser, or your account may not use Envoyer; in that case ask an admin.',
            default => 'the login page reported an error. Try again.',
        });
    }

    /**
     * Only call this with the lock. The old tokens stop at once, so the new ones
     * are stored before anyone uses them.
     */
    private function refresh(McpTokens $tokens): McpTokens
    {
        $fresh = $this->oauth->refresh($tokens->refreshToken);

        if ($fresh === null) {
            $newer = $this->storedTokens();

            return $newer !== null && $newer->refreshToken !== $tokens->refreshToken
                ? $newer
                : throw self::refused();
        }

        $this->store($fresh);
        $this->refreshedAccessToken = $fresh->accessToken;

        return $fresh;
    }

    /**
     * An expired access token cannot end the login, while its refresh token still
     * works for months. It is refreshed first, so that one stops as well.
     */
    private function end(McpTokens $tokens, bool $isStored): bool
    {
        if ($tokens->needsRefresh()) {
            $tokens = $this->oauth->refresh($tokens->refreshToken);

            if ($tokens === null) {
                return false;
            }

            if ($isStored) {
                $this->store($tokens);
            }
        }

        return $this->oauth->revoke($tokens->accessToken);
    }

    /**
     * For a login that is not in the keychain (any more). False when the MCP
     * could not be asked.
     */
    private function endUnstored(McpTokens $tokens): bool
    {
        try {
            $this->end($tokens, isStored: false);

            return true;
        } catch (EnvoyerApiException) {
            return false;
        }
    }

    private function storedTokens(bool $ignoreUnreadable = false): ?McpTokens
    {
        $value = $this->keychain->read();

        if ($value === null) {
            return null;
        }

        $tokens = McpTokens::fromString($value);

        return $tokens !== null || $ignoreUnreadable
            ? $tokens
            : throw EnvoyerApiException::loginRequired('read your login', 'what the keychain holds is not a login.');
    }

    private function store(McpTokens $tokens): void
    {
        try {
            $this->keychain->write($tokens->toString());
        } catch (InvalidArgumentException) {
            throw EnvoyerApiException::withMessage('store your login', 'the Nettt MCP gave a login that does not fit in the keychain. Report this to an admin.');
        }
    }
}
