<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Services;

use Illuminate\Support\Facades\File;
use stdClass;

use function Laravel\Prompts\info;
use function Laravel\Prompts\multiselect;
use function Laravel\Prompts\spin;
use function Laravel\Prompts\warning;

final class SkillsPublisher
{
    /**
     * Skills this package used to ship. Every publish removes them from the project, because
     * Boost treats a leftover `.ai/skills/<name>` as a user skill and keeps linking it forever.
     */
    public const RETIRED_SKILLS = [
        'nettt-snippet', // Nettt Snippets was shut down
        'nettt-tickets-check', // renamed to nettt-tickets-deliver
    ];

    /**
     * `.ai/skills` plus the default skill folders of every agent Boost supports.
     */
    private const SKILL_DIRECTORIES = [
        '.ai/skills',
        '.agents/skills',
        '.claude/skills',
        '.cursor/skills',
        '.factory/skills',
        '.github/skills',
        '.grok/skills',
        '.junie/skills',
        '.kiro/skills',
        '.pi/skills',
    ];

    private string $sourcePath;

    private string $basePath;

    private string $targetPath;

    public function __construct(?string $basePath = null)
    {
        $this->sourcePath = dirname(__DIR__, 2).'/resources/boost/skills';
        $this->basePath = $basePath ?? base_path();
        $this->targetPath = $this->basePath.'/.ai/skills';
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

    /**
     * @return list<string> the retired skills that were found and removed
     */
    public function removeRetiredSkills(): array
    {
        $removed = [];

        foreach (self::RETIRED_SKILLS as $skillName) {
            foreach (self::SKILL_DIRECTORIES as $directory) {
                if ($this->removePath($this->basePath.'/'.$directory.'/'.$skillName)) {
                    $removed[$skillName] = $skillName;
                }
            }
        }

        foreach ($this->removeFromBoostConfig(self::RETIRED_SKILLS) as $skillName) {
            $removed[$skillName] = $skillName;
        }

        return array_values($removed);
    }

    private function publishSkills(array $skillNames, bool $silent = false): int
    {
        $retired = $this->removeRetiredSkills();

        if ($retired !== [] && ! $silent) {
            info(sprintf('Removed retired skills: %s', implode(', ', $retired)));
        }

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

    private function removePath(string $path): bool
    {
        // A symlink is removed itself; deleteDirectory() would empty the folder it points to.
        if (is_link($path)) {
            return unlink($path);
        }

        if (is_dir($path)) {
            return File::deleteDirectory($path);
        }

        return false;
    }

    /**
     * Boost tracks installed skills in `boost.json`; a stale entry there is harmless but noisy.
     *
     * @param  list<string>  $skillNames
     * @return list<string> the skill names that were removed from `boost.json`
     */
    private function removeFromBoostConfig(array $skillNames): array
    {
        $path = $this->basePath.'/boost.json';

        if (! is_file($path)) {
            return [];
        }

        $config = json_decode((string) file_get_contents($path));

        if (! $config instanceof stdClass || ! isset($config->skills) || ! is_array($config->skills)) {
            return [];
        }

        $found = array_values(array_intersect($skillNames, $config->skills));

        if ($found === []) {
            return [];
        }

        $config->skills = array_values(array_diff($config->skills, $skillNames));

        file_put_contents($path, json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);

        return $found;
    }

    private function ensureDirectory(string $path): void
    {
        if (! is_dir($path)) {
            mkdir($path, 0755, true);
        }
    }
}
