<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Strategies\Install;

interface InstallStrategy
{
    /** @return array<string> */
    public function getFilesToRemove(): array;

    /** @return array<string> */
    public function getDirectoriesToRemove(): array;

    public function getMigrationMessage(): string;

    public function postRemoval(): void;
}
