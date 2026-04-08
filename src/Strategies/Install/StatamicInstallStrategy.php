<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Strategies\Install;

final class StatamicInstallStrategy implements InstallStrategy
{
    /** @return array<string> */
    public function getFilesToRemove(): array
    {
        return [
            // scripts/ directory files
            'scripts/deploy.sh',
            'scripts/pullcontent.sh',
            'scripts/pushcontent.sh',
            'scripts/release.sh',
            'scripts/commit.sh',
            'scripts/dev.sh',
            // root level files
            'deploy.sh',
            'pullcontent.sh',
            'pushcontent.sh',
            'dev.sh',
            'release.sh',
            'commit.sh',
            'nettt',
            'gitdeploy.sh',
            'git-deploy.sh',
        ];
    }

    /** @return array<string> */
    public function getDirectoriesToRemove(): array
    {
        return [
            'githooks',
            'scripts',
        ];
    }

    public function getMigrationMessage(): string
    {
        return 'This will migrate your Statamic project from shell scripts to the nettt-tools package.';
    }

    public function postRemoval(): void {}
}
