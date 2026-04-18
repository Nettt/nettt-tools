<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Services;

use Illuminate\Database\Events\QueryExecuted;

final class QueryLogger
{
    public const MAX_QUERIES = 100;

    public const MAX_BINDING_LENGTH = 200;

    /** @var array<int, array{sql: string, bindings: array<int, mixed>, raw_sql: string, time: float, connection: string}> */
    private array $queries = [];

    public function record(QueryExecuted $event): void
    {
        if (count($this->queries) >= self::MAX_QUERIES) {
            array_shift($this->queries);
        }

        $bindings = $this->normalizeBindings($event->bindings);

        $this->queries[] = [
            'sql' => $event->sql,
            'bindings' => $bindings,
            'raw_sql' => self::toRawSql($event->sql, $bindings),
            'time' => (float) $event->time,
            'connection' => (string) $event->connectionName,
        ];
    }

    /** @return array<int, array{sql: string, bindings: array<int, mixed>, raw_sql: string, time: float, connection: string}> */
    public function all(): array
    {
        return $this->queries;
    }

    /**
     * Substitute bindings into a parameterized SQL string for debugging output.
     *
     * @param  array<int, mixed>  $bindings
     */
    public static function toRawSql(string $sql, array $bindings): string
    {
        if ($bindings === []) {
            return $sql;
        }

        $index = 0;

        return (string) preg_replace_callback('/\?/', function () use ($bindings, &$index): string {
            if (! array_key_exists($index, $bindings)) {
                return '?';
            }

            $value = $bindings[$index++];

            return match (true) {
                $value === null => 'NULL',
                is_bool($value) => $value ? '1' : '0',
                is_int($value), is_float($value) => (string) $value,
                default => "'".str_replace("'", "''", (string) $value)."'",
            };
        }, $sql);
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
