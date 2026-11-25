<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Support;

use BackedEnum;
use Closure;
use DateTimeInterface;
use Illuminate\Support\Facades\Log;
use Nettt\NetttTools\Jobs\ReportErrorJob;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Throwable;
use UnitEnum;

/**
 * Keeps error-report payloads transportable. The payload is serialized when the
 * job is dispatched and JSON-encoded when it is sent; an object (an uploaded
 * file, a closure, a model in the log context) or invalid UTF-8 anywhere in it
 * used to make that fail, and the original error was lost.
 */
final class ErrorPayload
{
    public const MAX_DEPTH = 20;

    /**
     * Turn any value into plain scalars and arrays. Uploaded files become a
     * short description, other objects and resources a readable placeholder.
     */
    public static function sanitize(mixed $value, int $depth = 0): mixed
    {
        if ($value === null || is_bool($value) || is_int($value)) {
            return $value;
        }

        if (is_float($value)) {
            return is_finite($value) ? $value : (string) $value;
        }

        if (is_string($value)) {
            return mb_check_encoding($value, 'UTF-8') ? $value : mb_scrub($value, 'UTF-8');
        }

        if (is_array($value)) {
            if ($depth >= self::MAX_DEPTH) {
                return '[max depth reached]';
            }

            $sanitized = [];
            foreach ($value as $key => $item) {
                $key = is_string($key) ? self::sanitize($key) : $key;
                $sanitized[$key] = self::sanitize($item, $depth + 1);
            }

            return $sanitized;
        }

        if (is_object($value)) {
            return self::describeObject($value);
        }

        // Resources (open or closed) and anything else PHP may add.
        return '['.gettype($value).']';
    }

    /**
     * Guarantee the payload survives serialization and JSON encoding. When it
     * does not, drop the request input and log context first, and fall back to
     * the bare error when even that fails, so the error is always reported.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function transportable(array $payload): array
    {
        $failure = self::transportFailure($payload);
        if ($failure === null) {
            return $payload;
        }

        Log::warning('Nettt error reporter stripped an untransportable payload', [
            'exception_class' => is_string($payload['exception_class'] ?? null) ? $payload['exception_class'] : null,
            'reason' => $failure,
        ]);

        $stripped = $payload;
        $context = is_array($stripped['context'] ?? null) ? $stripped['context'] : [];
        unset($context['input'], $context['log_context']);
        $context['reporter_warning'] = 'Request input and log context were dropped because the payload could not be sent: '.$failure;
        $stripped['context'] = $context;

        if (self::transportFailure($stripped) === null) {
            return $stripped;
        }

        return self::minimal($payload, $failure);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function transportFailure(array $payload): ?string
    {
        try {
            serialize(new ReportErrorJob($payload));
            json_encode($payload, JSON_THROW_ON_ERROR);

            return null;
        } catch (Throwable $e) {
            return $e->getMessage() !== '' ? $e->getMessage() : $e::class;
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private static function minimal(array $payload, string $failure): array
    {
        $scalar = static function (string $key, string|int $default) use ($payload): string|int {
            $value = $payload[$key] ?? null;

            if (is_int($value) || is_string($value)) {
                return is_string($value) ? (string) self::sanitize($value) : $value;
            }

            return $default;
        };

        return [
            'version' => $scalar('version', 0),
            'exception_class' => $scalar('exception_class', 'Unknown'),
            'message' => $scalar('message', '(empty)'),
            'file' => $scalar('file', ''),
            'line' => $scalar('line', 0),
            'url' => $scalar('url', ''),
            'method' => $scalar('method', ''),
            'stack_trace' => [],
            'context' => [
                'reporter_warning' => 'Only the bare error was sent because the payload could not be sent: '.self::sanitize($failure),
            ],
            'environment' => $scalar('environment', ''),
            'app_name' => $scalar('app_name', ''),
            'occurred_at' => $scalar('occurred_at', ''),
        ];
    }

    private static function describeObject(object $value): mixed
    {
        try {
            if ($value instanceof UploadedFile) {
                return self::describeUploadedFile($value);
            }

            if ($value instanceof BackedEnum) {
                return $value->value;
            }

            if ($value instanceof UnitEnum) {
                return $value->name;
            }

            if ($value instanceof DateTimeInterface) {
                return $value->format(DateTimeInterface::ATOM);
            }

            if ($value instanceof Closure) {
                return '[Closure]';
            }

            if (method_exists($value, 'getKey')) {
                $key = $value->getKey();

                return $value::class.(is_scalar($key) ? '#'.$key : '');
            }
        } catch (Throwable) {
            // fall through to the class name
        }

        return '[object '.$value::class.']';
    }

    /**
     * @return array{file: string, size: int|null, mime: string|null, error: int}
     */
    private static function describeUploadedFile(UploadedFile $file): array
    {
        try {
            $size = $file->getSize();
        } catch (Throwable) {
            $size = false;
        }

        return [
            'file' => (string) self::sanitize($file->getClientOriginalName()),
            'size' => is_int($size) ? $size : null,
            'mime' => $file->getClientMimeType() !== '' ? (string) self::sanitize($file->getClientMimeType()) : null,
            'error' => $file->getError(),
        ];
    }
}
