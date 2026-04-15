<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Strategies\Sync;

use Nettt\NetttTools\Enums\ProjectType;

interface SyncStrategy
{
    public function pullAssets(ProjectType $type): int;

    public function pushAssets(ProjectType $type): int;

    public function pullStatamicContent(): int;

    public function pushStatamicContent(): int;

    public function pullDatabase(): int;

    public function pushDatabase(): int;

    public function validateConnection(): bool;

    public function localDatabaseExists(): bool;

    public function remoteDatabaseExists(): bool;

    /**
     * @return array<int, string>
     */
    public function missingLocalPaths(ProjectType $type): array;

    /**
     * @return array<int, string>
     */
    public function missingRemotePaths(ProjectType $type): array;

    /**
     * @return array<int, string>
     */
    public function missingLocalContentPaths(): array;

    /**
     * @return array<int, string>
     */
    public function missingRemoteContentPaths(): array;
}
