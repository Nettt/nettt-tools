<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Strategies\Install;

final class LaravelInstallStrategy implements InstallStrategy
{
    /** @return array<string> */
    public function getFilesToRemove(): array
    {
        return [
            'gitdeploy.sh',
            'git-deploy.sh',
        ];
    }

    /** @return array<string> */
    public function getDirectoriesToRemove(): array
    {
        return [];
    }

    public function getMigrationMessage(): string
    {
        return 'This will remove legacy deployment scripts from your Laravel project.';
    }

    public function postRemoval(): void {}
}
