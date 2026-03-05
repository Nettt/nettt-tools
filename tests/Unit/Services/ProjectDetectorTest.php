<?php

declare(strict_types=1);

use Nettt\NetttTools\Enums\Environment;
use Nettt\NetttTools\Enums\ProjectType;
use Nettt\NetttTools\Services\ProjectDetector;

it('detects local environment', function () {
    config()->set('app.env', 'local');

    $detector = new ProjectDetector;

    expect($detector->detectEnvironment())->toBe(Environment::Local);
});

it('detects production environment', function () {
    config()->set('app.env', 'production');

    $detector = new ProjectDetector;

    expect($detector->detectEnvironment())->toBe(Environment::Production);
});

it('treats unknown environments as local', function () {
    config()->set('app.env', 'staging');

    $detector = new ProjectDetector;

    expect($detector->detectEnvironment())->toBe(Environment::Local);
});

it('uses configured project type when set', function () {
    config()->set('nettt-tools.project_type', 'statamic');

    $detector = new ProjectDetector;

    expect($detector->detectProjectType())->toBe(ProjectType::Statamic);
});

it('uses configured laravel project type when set', function () {
    config()->set('nettt-tools.project_type', 'laravel');

    $detector = new ProjectDetector;

    expect($detector->detectProjectType())->toBe(ProjectType::Laravel);
});

it('defaults to laravel when project type is not configured and statamic is not detected', function () {
    config()->set('nettt-tools.project_type', null);

    $detector = new ProjectDetector;

    expect($detector->detectProjectType())->toBe(ProjectType::Laravel);
});

it('ignores invalid configured project type', function () {
    config()->set('nettt-tools.project_type', 'invalid');

    $detector = new ProjectDetector;

    expect($detector->detectProjectType())->toBe(ProjectType::Laravel);
});

it('has isLaravelProject method that returns boolean', function () {
    $detector = new ProjectDetector;

    expect($detector->isLaravelProject())->toBeBool();
});
