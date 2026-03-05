<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Strategies\Sync;

use Nettt\NetttTools\Enums\ProjectType;

interface SyncStrategy
{
    public function pullAssets(ProjectType $type): int;

    public function pushAssets(ProjectType $type): int;

    public function pullDatabase(): int;

    public function pushDatabase(): int;

    public function createRemoteBackup(ProjectType $type): void;

    public function validateConnection(): bool;
}
