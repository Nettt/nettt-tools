<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Services;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Date;
use Nettt\NetttTools\Exceptions\EnvoyerApiException;
use Nettt\NetttTools\Support\McpHttp;
use Nettt\NetttTools\Support\McpTokens;
use SensitiveParameter;

/**
 * The login server of the Nettt MCP: authorization code with PKCE for a public
 * client. Contract: documentation/envoyer/README.md in the mcp repository.
 */
final class McpOAuth
{
    /**
     * Public, there is no secret.
     */
    public const CLIENT_ID = '5cd54c08-6110-4039-abcd-4d06ed1903b9';

    private const SCOPE = 'envoyer';

    private const TIMEOUT_SECONDS = 30;

    public function __construct(
        private readonly McpHttp $http,
    ) {}

    public static function authorizeUrl(string $redirectUri, string $state, #[SensitiveParameter] string $codeVerifier): string
    {
        return McpHttp::BASE_URL.'/oauth/authorize?'.http_build_query([
            'response_type' => 'code',
            'client_id' => self::CLIENT_ID,
            'redirect_uri' => $redirectUri,
            'scope' => self::SCOPE,
            'state' => $state,
            'code_challenge' => self::base64Url(hash('sha256', $codeVerifier, binary: true)),
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public static function randomValue(): string
    {
        return self::base64Url(random_bytes(48));
    }

    public function exchange(
        #[SensitiveParameter] string $code,
        #[SensitiveParameter] string $codeVerifier,
        string $redirectUri,
    ): McpTokens {
        return $this->requestTokens('log in', [
            'grant_type' => 'authorization_code',
            'client_id' => self::CLIENT_ID,
            'redirect_uri' => $redirectUri,
            'code_verifier' => $codeVerifier,
            'code' => $code,
        ]) ?? throw EnvoyerApiException::loginRequired('log in', 'the Nettt MCP did not accept the answer of the browser.');
    }

    /**
     * Null when the MCP refuses the refresh token: used, expired or revoked.
     */
    public function refresh(#[SensitiveParameter] string $refreshToken): ?McpTokens
    {
        return $this->requestTokens('refresh your login', [
            'grant_type' => 'refresh_token',
            'client_id' => self::CLIENT_ID,
            'refresh_token' => $refreshToken,
        ]);
    }

    /**
     * False when the MCP no longer knows this access.
     */
    public function revoke(#[SensitiveParameter] string $accessToken): bool
    {
        $response = $this->send('end your login', fn (): Response => $this->http
            ->request(self::TIMEOUT_SECONDS)
            ->withToken($accessToken)
            ->delete('/api/v1/connection'));

        return match (true) {
            $response->successful() => true,
            $response->status() === 401 => false,
            default => throw self::unusable('end your login', $response),
        };
    }

    /**
     * @param  array<string, string>  $form
     */
    private function requestTokens(string $action, #[SensitiveParameter] array $form): ?McpTokens
    {
        $requestedAt = Date::now()->getTimestamp();

        $response = $this->send($action, fn (): Response => $this->http
            ->request(self::TIMEOUT_SECONDS)
            ->asForm()
            ->post('/oauth/token', $form));

        if ($response->clientError() && $response->json('error') === 'invalid_grant') {
            return null;
        }

        $tokens = $response->successful() ? McpTokens::fromResponse($response->json(), $requestedAt) : null;

        return $tokens ?? throw self::unusable($action, $response);
    }

    /**
     * @param  Closure(): Response  $request
     */
    private function send(string $action, Closure $request): Response
    {
        try {
            return $request();
        } catch (ConnectionException) {
            throw EnvoyerApiException::withMessage($action, 'the Nettt MCP did not answer in time or could not be reached. Try again later.');
        }
    }

    /**
     * Names the error code of the server, never the rest of its answer.
     */
    private static function unusable(string $action, Response $response): EnvoyerApiException
    {
        $error = $response->json('error');
        $detail = is_string($error) && preg_match('/^[a-z_]{1,40}$/D', $error) === 1 ? ", {$error}" : '';

        return EnvoyerApiException::withMessage($action, match (true) {
            $response->status() === 429 => 'too many attempts. Wait a minute and try again.',
            $response->status() === 503 && is_string($error) && $error !== '' => $error,
            $response->serverError() => "the Nettt MCP cannot handle this now (HTTP {$response->status()}). Try again later.",
            default => "the Nettt MCP gave no usable answer (HTTP {$response->status()}{$detail}). Update nettt/nettt-tools, or report this to an admin.",
        }, $response->status());
    }

    private static function base64Url(#[SensitiveParameter] string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
