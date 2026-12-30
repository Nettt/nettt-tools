<?php

declare(strict_types=1);

/**
 * A login server that follows the contract of the Nettt MCP, for `php -S`. State
 * lives in the file FAKE_MCP_STATE. Tokens work once: a refresh ends the old pair
 * at once, and a second refresh with the same token is refused.
 */
$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$clientId = '5cd54c08-6110-4039-abcd-4d06ed1903b9';

$answer = static function (int $status, mixed $body = null): never {
    http_response_code($status);
    header('Content-Type: application/json');
    echo $body === null ? '' : json_encode($body);
    exit;
};

$handle = fopen(getenv('FAKE_MCP_STATE'), 'c+');
flock($handle, LOCK_EX);
$state = json_decode((string) stream_get_contents($handle), true) ?: ['issued' => 0, 'codes' => [], 'refresh' => [], 'log' => []];

$save = static function () use ($handle, &$state): void {
    ftruncate($handle, 0);
    rewind($handle);
    fwrite($handle, json_encode($state));
    fflush($handle);
};

$issue = static function () use (&$state): array {
    $number = ++$state['issued'];
    // As long as the real ones, so the keychain command is tested with them.
    $accessToken = "access-{$number}.".str_repeat('a', 1100);
    $refreshToken = "refresh-{$number}-".str_repeat('b', 900);
    $state['refresh'][$refreshToken] = $accessToken;

    return ['token_type' => 'Bearer', 'expires_in' => (int) (getenv('FAKE_MCP_EXPIRES_IN') ?: 86400), 'access_token' => $accessToken, 'refresh_token' => $refreshToken];
};

$state['log'][] = "{$_SERVER['REQUEST_METHOD']} {$path}".(isset($_POST['grant_type']) ? " {$_POST['grant_type']}" : '');
$save();

if ($path === '/oauth/authorize') {
    if ($_GET['client_id'] !== $clientId || $_GET['scope'] !== 'envoyer' || $_GET['code_challenge_method'] !== 'S256' || $_GET['state'] === ''
        || preg_match('#^http://127\.0\.0\.1:\d+/callback$#', $_GET['redirect_uri']) !== 1) {
        $answer(400, ['error' => 'invalid_request']);
    }

    $code = bin2hex(random_bytes(200));
    $state['codes'][$code] = [$_GET['code_challenge'], $_GET['redirect_uri']];
    $save();
    header('Location: '.$_GET['redirect_uri'].'?'.http_build_query(['code' => $code, 'state' => $_GET['state']]));
    $answer(302);
}

if ($path === '/oauth/token') {
    if (($_POST['client_id'] ?? '') !== $clientId) {
        $answer(401, ['error' => 'invalid_client']);
    }

    if ($_POST['grant_type'] === 'authorization_code') {
        [$challenge, $redirectUri] = $state['codes'][$_POST['code']] ?? ['', ''];
        unset($state['codes'][$_POST['code']]);
        $sent = rtrim(strtr(base64_encode(hash('sha256', $_POST['code_verifier'], true)), '+/', '-_'), '=');

        if (! hash_equals($challenge, $sent) || $redirectUri !== $_POST['redirect_uri']) {
            $save();
            $answer(400, ['error' => 'invalid_grant']);
        }
    } elseif (! isset($state['refresh'][$_POST['refresh_token']])) {
        $answer(400, ['error' => 'invalid_grant']);
    } else {
        unset($state['refresh'][$_POST['refresh_token']]);
    }

    $tokens = $issue();
    $save();
    flock($handle, LOCK_UN);
    // Gives another process the time to refresh with the old token as well.
    usleep((int) (getenv('FAKE_MCP_DELAY_MS') ?: 0) * 1000);
    $answer(200, $tokens);
}

$accessToken = substr($_SERVER['HTTP_AUTHORIZATION'] ?? '', strlen('Bearer '));
$refreshToken = array_search($accessToken, $state['refresh'], true);

if ($refreshToken === false) {
    $answer(401, ['error' => 'Ongeldig, verlopen of ingetrokken token.']);
}

if ($path === '/api/v1/connection' && $_SERVER['REQUEST_METHOD'] === 'DELETE') {
    unset($state['refresh'][$refreshToken]);
    $save();
    $answer(204);
}

$answer(200, $path === '/api/v1/me'
    ? ['email' => 'kevin@example.com', 'name' => 'Kevin (Envoyer)', 'is_admin' => false, 'bundles' => []]
    : ['tool' => basename($path), 'result' => ['text' => json_encode(['projects' => [['id' => 1, 'name' => 'Voorbeeld']]]), 'is_error' => false]]);
