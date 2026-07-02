<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Services;

/**
 * Tracks what the process was doing when an exception occurred (queue job or
 * console command), so error reports for non-HTTP errors carry reproduction
 * context. A running job takes precedence over the console command that
 * started the worker; when the job finishes the console context is restored.
 */
final class RuntimeContext
{
    /** @var array<string, mixed>|null */
    private ?array $console = null;

    /** @var array<string, mixed>|null */
    private ?array $job = null;

    /**
     * @param  array<string, mixed>  $context
     */
    public function setConsole(array $context): void
    {
        $this->console = $context;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function setJob(array $context): void
    {
        $this->job = $context;
    }

    public function clearJob(): void
    {
        $this->job = null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function current(): ?array
    {
        return $this->job ?? $this->console;
    }
}
