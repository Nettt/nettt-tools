<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Nettt\NetttTools\Services\SkillsPublisher;

beforeEach(function () {
    $this->project = sys_get_temp_dir().'/nettt-skills-'.bin2hex(random_bytes(6));
    mkdir($this->project, 0755, true);

    $this->makeSkill = function (string $path): void {
        mkdir($this->project.'/'.$path, 0755, true);
        file_put_contents($this->project.'/'.$path.'/SKILL.md', "---\nname: ".basename($path)."\n---\n");
    };
});

afterEach(function () {
    File::deleteDirectory($this->project);
});

it('removes retired skills from .ai/skills and every agent skill folder', function () {
    ($this->makeSkill)('.ai/skills/nettt-tickets-check');
    ($this->makeSkill)('.agents/skills/nettt-tickets-check');
    ($this->makeSkill)('.ai/skills/my-own-skill');
    mkdir($this->project.'/.claude/skills', 0755, true);
    symlink('../../.ai/skills/nettt-tickets-check', $this->project.'/.claude/skills/nettt-tickets-check');

    $removed = (new SkillsPublisher($this->project))->removeRetiredSkills();

    expect($removed)->toBe(['nettt-tickets-check'])
        ->and(file_exists($this->project.'/.ai/skills/nettt-tickets-check'))->toBeFalse()
        ->and(file_exists($this->project.'/.agents/skills/nettt-tickets-check'))->toBeFalse()
        ->and(is_link($this->project.'/.claude/skills/nettt-tickets-check'))->toBeFalse()
        ->and(file_exists($this->project.'/.ai/skills/my-own-skill/SKILL.md'))->toBeTrue();
});

it('unlinks a symlinked skill without emptying the folder it points to', function () {
    ($this->makeSkill)('elsewhere/kept');
    mkdir($this->project.'/.claude/skills', 0755, true);
    symlink('../../elsewhere/kept', $this->project.'/.claude/skills/nettt-tickets-check');

    (new SkillsPublisher($this->project))->removeRetiredSkills();

    expect(is_link($this->project.'/.claude/skills/nettt-tickets-check'))->toBeFalse()
        ->and(file_exists($this->project.'/elsewhere/kept/SKILL.md'))->toBeTrue();
});

it('removes retired skills from the skills Boost tracks in boost.json', function () {
    file_put_contents($this->project.'/boost.json', json_encode([
        'agents' => ['claude_code', 'codex'],
        'mcp' => true,
        'skills' => ['nettt-commit', 'nettt-tickets-check', 'nettt-release'],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);

    $removed = (new SkillsPublisher($this->project))->removeRetiredSkills();

    $config = json_decode(file_get_contents($this->project.'/boost.json'), true);

    expect($removed)->toBe(['nettt-tickets-check'])
        ->and($config['skills'])->toBe(['nettt-commit', 'nettt-release'])
        ->and($config['agents'])->toBe(['claude_code', 'codex'])
        ->and($config['mcp'])->toBeTrue();
});

it('leaves a project without retired skills untouched', function () {
    ($this->makeSkill)('.ai/skills/nettt-commit');
    $boost = json_encode(['skills' => ['nettt-commit']], JSON_PRETTY_PRINT).PHP_EOL;
    file_put_contents($this->project.'/boost.json', $boost);

    $removed = (new SkillsPublisher($this->project))->removeRetiredSkills();

    expect($removed)->toBe([])
        ->and(file_get_contents($this->project.'/boost.json'))->toBe($boost)
        ->and(file_exists($this->project.'/.ai/skills/nettt-commit/SKILL.md'))->toBeTrue();
});

it('removes retired skills when publishing the bundled skills', function () {
    ($this->makeSkill)('.ai/skills/nettt-tickets-check');

    (new SkillsPublisher($this->project))->publishAll(silent: true);

    expect(file_exists($this->project.'/.ai/skills/nettt-tickets-check'))->toBeFalse()
        ->and(file_exists($this->project.'/.ai/skills/nettt-tickets-deliver/SKILL.md'))->toBeTrue();
});

it('no longer ships any retired skill', function (string $skillName) {
    expect(is_dir(dirname(__DIR__, 3).'/resources/boost/skills/'.$skillName))->toBeFalse();
})->with(SkillsPublisher::RETIRED_SKILLS);
