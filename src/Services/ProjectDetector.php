<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Services;

use Nettt\NetttTools\Enums\Environment;
use Nettt\NetttTools\Enums\ProjectType;
use Statamic\Statamic;

final class ProjectDetector
{
    public function detectEnvironment(): Environment
    {
        $appEnv = config('app.env', 'local');

        return match ($appEnv) {
            'production', 'prod' => Environment::Production,
            default => Environment::Local,
        };
    }

    public function detectProjectType(): ProjectType
    {
        $configured = config('nettt-tools.project_type');

        if ($configured !== null && $type = ProjectType::tryFrom($configured)) {
            return $type;
        }

        return $this->autoDetectProjectType();
    }

    public function isLaravelProject(): bool
    {
        return $this->composerRequires('laravel/framework');
    }

    private function autoDetectProjectType(): ProjectType
    {
        if ($this->isStatamic()) {
            return ProjectType::Statamic;
        }

        return ProjectType::Laravel;
    }

    private function isStatamic(): bool
    {
        if (class_exists(Statamic::class)) {
            return true;
        }

        return $this->composerRequires('statamic/cms');
    }

    private function composerRequires(string $package): bool
    {
        $composerPath = base_path('composer.json');

        if (! file_exists($composerPath)) {
            return false;
        }

        $composer = json_decode(file_get_contents($composerPath), true);

        return isset($composer['require'][$package])
            || isset($composer['require-dev'][$package]);
    }
}
