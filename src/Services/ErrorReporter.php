<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Services;

use Composer\InstalledVersions;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Nettt\NetttTools\Jobs\ReportErrorJob;
use Nettt\NetttTools\Support\ErrorPayload;
use Nettt\NetttTools\Support\PackageHelper;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

final class ErrorReporter
{
    /**
     * Payload format version. The server accepts unknown fields, so bumping
     * this never breaks older servers; it lets the server branch on shape.
     */
    public const PAYLOAD_VERSION = 2;

    public const ENVIRONMENTS = ['production', 'staging'];

    public const IGNORED_EXCEPTIONS = [
        AuthenticationException::class,
        ValidationException::class,
        AuthorizationException::class,
        NotFoundHttpException::class,
        MethodNotAllowedHttpException::class,
    ];

    public const FATAL_TYPES = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR];

    private const MAX_REMEMBERED = 50;

    public const REDACT_KEYS = [
        'password',
        'password_confirmation',
        'token',
        'api_token',
        '_token',
        'secret',
        'authorization',
        'cookie',
        'set-cookie',
        'x-csrf-token',
        'x-xsrf-token',
        'remember_token',
    ];

    public const SAFE_HEADERS = [
        'accept',
        'accept-encoding',
        'accept-language',
        'content-type',
        'content-length',
        'referer',
        'host',
        'origin',
        'x-forwarded-for',
        'x-forwarded-proto',
        'x-real-ip',
        'x-requested-with',
    ];

    public const MAX_BINDING_LENGTH = 200;

    /** @var array<string, true> */
    private array $reported = [];

    /**
     * Memoized per instance; the reporter is registered as a singleton, so in
     * practice this resolves once per process.
     *
     * @var array<string, string>|null
     */
    private ?array $git = null;

    private bool $gitResolved = false;

    public function report(Throwable $e): void
    {
        try {
            if (! $this->shouldReport($e)) {
                return;
            }

            $fingerprint = md5($e::class.'|'.$e->getFile().'|'.$e->getLine().'|'.$e->getMessage());
            if ($this->alreadyReported($fingerprint)) {
                return;
            }

            ReportErrorJob::dispatch(ErrorPayload::transportable($this->buildPayload($e)))->afterResponse();
        } catch (Throwable $reporterError) {
            Log::warning('Nettt error reporter failed to dispatch', [
                'original' => $e::class.': '.$e->getMessage(),
                'reporter_error' => $reporterError->getMessage(),
            ]);
        }
    }

    public function reportFatalNow(array $error): void
    {
        try {
            if (! in_array((int) ($error['type'] ?? 0), self::FATAL_TYPES, true)) {
                return;
            }

            if (! config('nettt-tools.error_reporter.enabled')) {
                return;
            }

            if (! self::isReportableEnvironment()) {
                return;
            }

            // An out-of-memory fatal leaves no headroom to build and send the
            // payload, so raise the limit slightly — but only upward, never below
            // the server's configured value.
            if (str_contains((string) ($error['message'] ?? ''), 'Allowed memory size')) {
                $this->raiseMemoryLimit();
            }

            $fingerprint = md5('fatal|'.($error['message'] ?? '').'|'.($error['file'] ?? '').'|'.($error['line'] ?? ''));
            if ($this->alreadyReported($fingerprint)) {
                return;
            }

            (new ReportErrorJob(ErrorPayload::transportable($this->buildPayloadFromFatal($error))))->handle();
        } catch (Throwable $reporterError) {
            Log::warning('Nettt error reporter failed to report fatal', [
                'reporter_error' => $reporterError->getMessage(),
            ]);
        }
    }

    private function shouldReport(Throwable $e): bool
    {
        if (! config('nettt-tools.error_reporter.enabled')) {
            return false;
        }

        if (! self::isReportableEnvironment()) {
            return false;
        }

        foreach (self::IGNORED_EXCEPTIONS as $ignored) {
            if (is_a($e, $ignored)) {
                return false;
            }
        }

        if ($this->isUnreportableHttpException($e)) {
            return false;
        }

        return true;
    }

    private function isUnreportableHttpException(Throwable $e): bool
    {
        if (! $e instanceof HttpExceptionInterface) {
            return false;
        }

        $status = $e->getStatusCode();

        return $status < 500 && $status !== 413;
    }

    private function alreadyReported(string $fingerprint): bool
    {
        if (isset($this->reported[$fingerprint])) {
            return true;
        }

        $this->reported[$fingerprint] = true;
        if (count($this->reported) > self::MAX_REMEMBERED) {
            array_shift($this->reported);
        }

        return false;
    }

    public static function isReportableEnvironment(): bool
    {
        $env = app()->environment();

        if (in_array($env, self::ENVIRONMENTS, true)) {
            return true;
        }

        return $env === 'local' && (bool) config('nettt-tools.error_reporter.local_enabled');
    }

    private function buildPayload(Throwable $e): array
    {
        $request = $this->safeRequest();

        return ErrorPayload::sanitize([
            'version' => self::PAYLOAD_VERSION,
            'exception_class' => $e::class,
            'message' => $e->getMessage() !== '' ? $e->getMessage() : '(empty)',
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'url' => $request['url'],
            'method' => $request['method'],
            'stack_trace' => $this->formatTrace($e),
            'context' => $this->buildContext($e, $request),
            'environment' => app()->environment(),
            'app_name' => (string) config('app.name'),
            'occurred_at' => now()->toIso8601String(),
        ]);
    }

    private function buildPayloadFromFatal(array $error): array
    {
        $request = $this->safeRequest();
        $type = (int) ($error['type'] ?? 0);
        $message = (string) ($error['message'] ?? '');

        return ErrorPayload::sanitize([
            'version' => self::PAYLOAD_VERSION,
            'exception_class' => 'FatalError ('.$this->fatalTypeName($type).')',
            'message' => $message !== '' ? $message : '(empty)',
            'file' => (string) ($error['file'] ?? ''),
            'line' => (int) ($error['line'] ?? 0),
            'url' => $request['url'],
            'method' => $request['method'],
            'stack_trace' => [],
            'context' => array_filter([
                'fatal' => true,
                'user_id' => $request['user_id'],
                'ip' => $request['ip'],
                'user_agent' => $request['user_agent'],
                'route' => $request['route'],
                'git' => $this->safeGit(),
                'runtime' => $this->safeRuntime(),
                'nettt_tools_version' => $this->safeNetttToolsVersion(),
                'hostname' => $this->safeHostname(),
                'memory_peak_mb' => round(memory_get_peak_usage(true) / 1024 / 1024, 2),
                'php_version' => PHP_VERSION,
                'laravel_version' => $this->safeLaravelVersion(),
            ], fn ($v) => $v !== null && $v !== [] && $v !== ''),
            'environment' => app()->environment(),
            'app_name' => (string) config('app.name'),
            'occurred_at' => now()->toIso8601String(),
        ]);
    }

    private function fatalTypeName(int $type): string
    {
        return match ($type) {
            E_ERROR => 'E_ERROR',
            E_PARSE => 'E_PARSE',
            E_CORE_ERROR => 'E_CORE_ERROR',
            E_COMPILE_ERROR => 'E_COMPILE_ERROR',
            default => 'E_UNKNOWN',
        };
    }

    private function safeRequest(): array
    {
        $default = [
            'url' => (string) config('app.url'),
            'method' => 'CLI',
            'ip' => null,
            'user_agent' => null,
            'input' => [],
            'user_id' => null,
            'headers' => [],
            'route' => null,
            'session_id' => null,
        ];

        try {
            $request = app('request');

            if (! is_object($request) || ! method_exists($request, 'fullUrl')) {
                return $default;
            }

            return [
                'url' => (string) $request->fullUrl() ?: (string) config('app.url'),
                'method' => (string) $request->method(),
                'ip' => (string) $request->ip(),
                'user_agent' => (string) $request->userAgent(),
                // Request::all() includes uploaded files; they cannot be serialized.
                'input' => (array) ErrorPayload::sanitize($request->all()),
                'user_id' => $this->safeUserId(),
                'headers' => $this->safeHeaders($request),
                'route' => $this->safeRoute($request),
                'session_id' => $this->safeSessionId($request),
            ];
        } catch (Throwable) {
            return $default;
        }
    }

    private function safeUserId(): int|string|null
    {
        try {
            return auth()->user()?->getAuthIdentifier();
        } catch (Throwable) {
            return null;
        }
    }

    private function safeHeaders(object $request): array
    {
        try {
            $all = $request->headers->all();
            $safe = [];
            foreach (self::SAFE_HEADERS as $name) {
                if (isset($all[$name]) && is_array($all[$name])) {
                    $safe[$name] = implode(', ', $all[$name]);
                }
            }

            return $safe;
        } catch (Throwable) {
            return [];
        }
    }

    private function safeRoute(object $request): ?array
    {
        try {
            $route = $request->route();
            if (! is_object($route) || ! method_exists($route, 'getName')) {
                return null;
            }

            $parameters = [];
            if (method_exists($route, 'parameters')) {
                foreach ($route->parameters() as $key => $value) {
                    if (is_object($value)) {
                        $parameters[$key] = method_exists($value, 'getKey')
                            ? $value::class.'#'.$value->getKey()
                            : $value::class;
                    } else {
                        $parameters[$key] = $value;
                    }
                }
            }

            $middleware = [];
            if (method_exists($route, 'gatherMiddleware')) {
                foreach ($route->gatherMiddleware() as $m) {
                    $middleware[] = is_string($m) ? $m : (is_object($m) ? $m::class : '');
                }
            }

            return [
                'name' => $route->getName(),
                'action' => method_exists($route, 'getActionName') ? $route->getActionName() : null,
                'parameters' => $this->redact($parameters),
                'middleware' => $middleware,
            ];
        } catch (Throwable) {
            return null;
        }
    }

    private function safeSessionId(object $request): ?string
    {
        try {
            if (! method_exists($request, 'hasSession') || ! $request->hasSession()) {
                return null;
            }

            return $request->session()->getId();
        } catch (Throwable) {
            return null;
        }
    }

    private function formatTrace(Throwable $e): array
    {
        $frames = [];
        foreach ($e->getTrace() as $frame) {
            $frames[] = [
                'file' => $frame['file'] ?? null,
                'line' => $frame['line'] ?? null,
                'class' => $frame['class'] ?? null,
                'type' => $frame['type'] ?? null,
                'function' => $frame['function'] ?? null,
            ];
        }

        return $frames;
    }

    private function buildContext(Throwable $e, array $request): array
    {
        $previous = [];
        $prev = $e->getPrevious();
        while ($prev instanceof Throwable) {
            $previous[] = [
                'class' => $prev::class,
                'message' => $prev->getMessage(),
                'file' => $prev->getFile(),
                'line' => $prev->getLine(),
            ];
            $prev = $prev->getPrevious();
        }

        return array_filter([
            'user_id' => $request['user_id'],
            'ip' => $request['ip'],
            'user_agent' => $request['user_agent'],
            'input' => $this->redact($request['input']),
            'headers' => $request['headers'],
            'route' => $request['route'],
            'session_id' => $request['session_id'],
            'query' => $this->queryContext($e),
            'queries' => $this->queriesContext(),
            'log_context' => $this->logContext(),
            'previous' => $previous,
            'git' => $this->safeGit(),
            'runtime' => $this->safeRuntime(),
            'nettt_tools_version' => $this->safeNetttToolsVersion(),
            'http_status' => $e instanceof HttpExceptionInterface ? $e->getStatusCode() : null,
            'hostname' => $this->safeHostname(),
            'memory_peak_mb' => round(memory_get_peak_usage(true) / 1024 / 1024, 2),
            'php_version' => PHP_VERSION,
            'laravel_version' => $this->safeLaravelVersion(),
        ], fn ($v) => $v !== null && $v !== [] && $v !== '');
    }

    private function queryContext(Throwable $e): ?array
    {
        if (! $e instanceof QueryException) {
            return null;
        }

        try {
            $bindings = [];
            foreach ($e->getBindings() as $value) {
                if (is_string($value) && strlen($value) > self::MAX_BINDING_LENGTH) {
                    $bindings[] = substr($value, 0, self::MAX_BINDING_LENGTH).'…';
                } elseif (is_string($value) && str_starts_with($value, '$2y$')) {
                    $bindings[] = '[REDACTED]';
                } else {
                    $bindings[] = $value;
                }
            }

            $sql = method_exists($e, 'getSql') ? $e->getSql() : null;

            return [
                'sql' => $sql,
                'bindings' => $bindings,
                'raw_sql' => is_string($sql) ? QueryLogger::toRawSql($sql, $bindings) : null,
            ];
        } catch (Throwable) {
            return null;
        }
    }

    private function queriesContext(): ?array
    {
        try {
            $logger = app(QueryLogger::class);
        } catch (Throwable) {
            return null;
        }

        $queries = $logger->all();
        if ($queries === []) {
            return null;
        }

        return $queries;
    }

    private function logContext(): array
    {
        try {
            // Facades resolve their methods through __callStatic, so method_exists()
            // on the facade is always false; only check that the facade exists.
            $facade = 'Illuminate\\Support\\Facades\\Context';
            if (class_exists($facade)) {
                return $this->redact((array) ErrorPayload::sanitize($facade::all()));
            }
        } catch (Throwable) {
            // fall through
        }

        return [];
    }

    /**
     * The deployed git commit (and branch when known). Resolution order:
     * explicit NETTT_RELEASE_COMMIT env (via config), the project's .git/HEAD
     * (Envoyer clones per release), Composer's root package reference.
     * Memoized per process; never throws.
     *
     * @return array<string, string>|null
     */
    private function safeGit(): ?array
    {
        if ($this->gitResolved) {
            return $this->git;
        }

        $this->gitResolved = true;

        try {
            $configured = config('nettt-tools.error_reporter.release_commit');
            if (is_string($configured) && $configured !== '') {
                return $this->git = ['commit' => $configured];
            }

            $head = base_path('.git/HEAD');
            if (is_readable($head)) {
                $contents = trim((string) file_get_contents($head));

                if (str_starts_with($contents, 'ref: ')) {
                    $ref = substr($contents, 5);
                    $refFile = base_path('.git/'.$ref);
                    $commit = is_readable($refFile) ? trim((string) file_get_contents($refFile)) : null;

                    return $this->git = array_filter([
                        'commit' => $commit,
                        'branch' => basename($ref),
                    ]) ?: null;
                }

                if ($contents !== '') {
                    return $this->git = ['commit' => $contents];
                }
            }

            $reference = InstalledVersions::getRootPackage()['reference'] ?? null;

            return $this->git = (is_string($reference) && $reference !== '' ? ['commit' => $reference] : null);
        } catch (Throwable) {
            return $this->git = null;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function safeRuntime(): ?array
    {
        try {
            return app(RuntimeContext::class)->current();
        } catch (Throwable) {
            return null;
        }
    }

    private function safeNetttToolsVersion(): ?string
    {
        try {
            return PackageHelper::getVersion('nettt/nettt-tools');
        } catch (Throwable) {
            return null;
        }
    }

    private function raiseMemoryLimit(): void
    {
        $current = ini_get('memory_limit');
        if ($current === false || $current === '' || $current === '-1') {
            return;
        }

        $bytes = $this->toBytes($current);
        if ($bytes <= 0) {
            return;
        }

        @ini_set('memory_limit', (string) ($bytes + 64 * 1024 * 1024));
    }

    private function toBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '') {
            return 0;
        }

        $number = (int) $value;

        return match (strtolower($value[strlen($value) - 1])) {
            'g' => $number * 1024 * 1024 * 1024,
            'm' => $number * 1024 * 1024,
            'k' => $number * 1024,
            default => $number,
        };
    }

    private function safeHostname(): ?string
    {
        try {
            $host = gethostname();

            return is_string($host) && $host !== '' ? $host : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function safeLaravelVersion(): ?string
    {
        try {
            return app()->version();
        } catch (Throwable) {
            return null;
        }
    }

    private function redact(array $input): array
    {
        array_walk_recursive($input, function (&$value, $key): void {
            if (in_array(strtolower((string) $key), self::REDACT_KEYS, true)) {
                $value = '[REDACTED]';
            }
        });

        return $input;
    }
}
