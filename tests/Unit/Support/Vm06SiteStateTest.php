<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Nettt\NetttTools\Support\Vm06SiteState;

beforeEach(function () {
    $this->statePath = base_path('.nettt-vm06-state.json');
    $this->backupGitignore = File::exists(base_path('.gitignore'))
        ? File::get(base_path('.gitignore'))
        : null;
    if (File::exists($this->statePath)) {
        File::delete($this->statePath);
    }
});

afterEach(function () {
    if (File::exists($this->statePath)) {
        File::delete($this->statePath);
    }
    foreach (glob(base_path('.nettt-vm06-state.json.broken-*')) ?: [] as $broken) {
        File::delete($broken);
    }
    if ($this->backupGitignore !== null) {
        File::put(base_path('.gitignore'), $this->backupGitignore);
    } elseif (File::exists(base_path('.gitignore'))) {
        File::delete(base_path('.gitignore'));
    }
});

it('starts fresh when no state file exists', function () {
    $state = Vm06SiteState::load('example.com', 'example');

    expect($state->isFresh())->toBeTrue()
        ->and($state->completedSteps())->toBe([])
        ->and(File::exists($this->statePath))->toBeFalse();
});

it('persists steps and reloads them', function () {
    $state = Vm06SiteState::load('example.com', 'example');
    $state->markCompleted(Vm06SiteState::STEP_SITE_CREATED);
    $state->markCompleted(
        Vm06SiteState::STEP_DATABASE_CREATED,
        ['db_credentials' => ['database' => 'x', 'username' => 'u', 'password' => 'p']],
    );

    $reloaded = Vm06SiteState::load('example.com', 'example');

    expect($reloaded->isCompleted(Vm06SiteState::STEP_SITE_CREATED))->toBeTrue()
        ->and($reloaded->isCompleted(Vm06SiteState::STEP_DATABASE_CREATED))->toBeTrue()
        ->and($reloaded->isCompleted(Vm06SiteState::STEP_ENVOYER_PROJECT_CREATED))->toBeFalse()
        ->and($reloaded->getDbCredentials())->toBe(['database' => 'x', 'username' => 'u', 'password' => 'p']);
});

it('writes state file with 0600 permissions', function () {
    $state = Vm06SiteState::load('example.com', 'example');
    $state->markCompleted(Vm06SiteState::STEP_SITE_CREATED);

    $perms = fileperms($this->statePath) & 0777;

    expect($perms)->toBe(0600);
});

it('refuses to load when state belongs to a different domain', function () {
    $state = Vm06SiteState::load('first.example.com', 'first');
    $state->markCompleted(Vm06SiteState::STEP_SITE_CREATED);

    Vm06SiteState::load('second.example.com', 'second');
})->throws(RuntimeException::class, 'A different launch is in progress');

it('quarantines a corrupt state file and starts fresh', function () {
    File::put($this->statePath, '{ this is not json');

    $state = Vm06SiteState::load('example.com', 'example');

    expect($state->isFresh())->toBeTrue()
        ->and(count(glob(base_path('.nettt-vm06-state.json.broken-*')) ?: []))->toBe(1);
});

it('deletes the state file on success', function () {
    $state = Vm06SiteState::load('example.com', 'example');
    $state->markCompleted(Vm06SiteState::STEP_SITE_CREATED);
    expect(File::exists($this->statePath))->toBeTrue();

    $state->delete();

    expect(File::exists($this->statePath))->toBeFalse();
});

it('adds itself to .gitignore on first persist', function () {
    File::put(base_path('.gitignore'), "vendor/\n");

    $state = Vm06SiteState::load('example.com', 'example');
    $state->markCompleted(Vm06SiteState::STEP_SITE_CREATED);

    expect(File::get(base_path('.gitignore')))->toContain('.nettt-vm06-state.json');
});

it('stores envoyer project and server ids', function () {
    $state = Vm06SiteState::load('example.com', 'example');
    $state->set('envoyer_project_id', 42);
    $state->set('envoyer_server_id', 7);

    expect($state->getEnvoyerProjectId())->toBe(42)
        ->and($state->getEnvoyerServerId())->toBe(7);
});
