<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Services;

use Illuminate\Support\Facades\File;

use function Laravel\Prompts\info;
use function Laravel\Prompts\multiselect;
use function Laravel\Prompts\spin;
use function Laravel\Prompts\warning;

final class SkillsPublisher
{
    private string $sourcePath;

    private string $targetPath;

    public function __construct()
    {
        $this->sourcePath = dirname(__DIR__, 2).'/resources/boost/skills';
        $this->targetPath = base_path('.ai/skills');
    }

    public function publish(): int
    {
        $availableSkills = $this->getAvailableSkills();

        if (empty($availableSkills)) {
            warning('No skills available to publish.');

            return 0;
        }

        info(sprintf('Found %d available skills.', count($availableSkills)));

        $selectedSkills = multiselect(
            label: 'Which skills would you like to publish?',
            options: $this->formatSkillOptions($availableSkills),
            default: array_keys($availableSkills),
            hint: 'Use space to select, enter to confirm.'
        );

        if (empty($selectedSkills)) {
            warning('No skills selected.');

            return 0;
        }

        return $this->publishSkills($selectedSkills);
    }

    public function publishAll(bool $silent = false): int
    {
        $availableSkills = $this->getAvailableSkills();

        if (empty($availableSkills)) {
            if (! $silent) {
                warning('No skills available to publish.');
            }

            return 0;
        }

        return $this->publishSkills(array_keys($availableSkills), $silent);
    }

    private function publishSkills(array $skillNames, bool $silent = false): int
    {
        $this->ensureDirectory($this->targetPath);

        $published = 0;

        foreach ($skillNames as $skillName) {
            if ($silent) {
                $result = $this->copySkill($skillName);
            } else {
                $result = spin(
                    callback: fn () => $this->copySkill($skillName),
                    message: sprintf('Publishing %s...', $skillName)
                );
            }

            if ($result) {
                $published++;
            }
        }

        if (! $silent) {
            info(sprintf('Published %d skills to %s', $published, $this->targetPath));
        }

        return 0;
    }

    private function copySkill(string $skillName): bool
    {
        $source = $this->sourcePath.'/'.$skillName;
        $target = $this->targetPath.'/'.$skillName;

        if (! is_dir($source)) {
            return false;
        }

        if (is_dir($target)) {
            File::deleteDirectory($target);
        }

        return File::copyDirectory($source, $target);
    }

    private function getAvailableSkills(): array
    {
        if (! is_dir($this->sourcePath)) {
            return [];
        }

        $skills = [];
        $directories = File::directories($this->sourcePath);

        foreach ($directories as $directory) {
            $name = basename($directory);
            $description = $this->getSkillDescription($directory);
            $skills[$name] = $description;
        }

        ksort($skills);

        return $skills;
    }

    private function getSkillDescription(string $directory): string
    {
        $manifestPath = $directory.'/manifest.json';

        if (file_exists($manifestPath)) {
            $manifest = json_decode(file_get_contents($manifestPath), true);

            return $manifest['description'] ?? basename($directory);
        }

        $readmePath = $directory.'/README.md';

        if (file_exists($readmePath)) {
            $content = file_get_contents($readmePath);
            $lines = explode("\n", $content);

            foreach ($lines as $line) {
                $line = trim($line);
                if (! empty($line) && ! str_starts_with($line, '#')) {
                    return substr($line, 0, 80);
                }
            }
        }

        return basename($directory);
    }

    private function formatSkillOptions(array $skills): array
    {
        $options = [];

        foreach ($skills as $name => $description) {
            $options[$name] = "{$name} - {$description}";
        }

        return $options;
    }

    private function ensureDirectory(string $path): void
    {
        if (! is_dir($path)) {
            mkdir($path, 0755, true);
        }
    }
}
