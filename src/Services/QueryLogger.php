<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Services;

use Illuminate\Database\Events\QueryExecuted;

final class QueryLogger
{
    public const MAX_QUERIES = 100;

    public const MAX_BINDING_LENGTH = 200;

    /** @var array<int, array{sql: string, bindings: array<int, mixed>, time: float, connection: string}> */
    private array $queries = [];

    public function record(QueryExecuted $event): void
    {
        if (count($this->queries) >= self::MAX_QUERIES) {
            array_shift($this->queries);
        }

        $this->queries[] = [
            'sql' => $event->sql,
            'bindings' => $this->normalizeBindings($event->bindings),
            'time' => (float) $event->time,
            'connection' => (string) $event->connectionName,
        ];
    }

    /** @return array<int, array{sql: string, bindings: array<int, mixed>, time: float, connection: string}> */
    public function all(): array
    {
        return $this->queries;
    }

    public function reset(): void
    {
        $this->queries = [];
    }

    /**
     * @param  array<int, mixed>  $bindings
     * @return array<int, mixed>
     */
    private function normalizeBindings(array $bindings): array
    {
        $normalized = [];
        foreach ($bindings as $value) {
            if (is_string($value) && str_starts_with($value, '$2y$')) {
                $normalized[] = '[REDACTED]';
            } elseif (is_string($value) && strlen($value) > self::MAX_BINDING_LENGTH) {
                $normalized[] = substr($value, 0, self::MAX_BINDING_LENGTH).'…';
            } elseif (is_scalar($value) || $value === null) {
                $normalized[] = $value;
            } else {
                $normalized[] = is_object($value) ? $value::class : gettype($value);
            }
        }

        return $normalized;
    }
}
