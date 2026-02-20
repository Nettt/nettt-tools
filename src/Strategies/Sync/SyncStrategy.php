<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Strategies\Sync;

use Nettt\NetttTools\Enums\ProjectType;

interface SyncStrategy
{
    public function pullAssets(ProjectType $type): int;

    public function pushAssets(ProjectType $type): int;

    public function pullDatabase(): int;

    public function supportsAssetPush(): bool;

    public function supportsDatabasePull(): bool;

    public function supportsRemoteBackup(): bool;

    public function createRemoteBackup(): void;

    public function validateConnection(): bool;
}
