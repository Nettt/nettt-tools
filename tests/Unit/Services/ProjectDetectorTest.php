<?php

declare(strict_types=1);

use Nettt\NetttTools\Enums\DeploymentTarget;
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

it('uses configured deployment target when set to self-hosted', function () {
    config()->set('nettt-tools.deployment_target', 'self-hosted');

    $detector = new ProjectDetector;

    expect($detector->detectDeploymentTarget())->toBe(DeploymentTarget::SelfHosted);
});

it('uses configured deployment target when set to laravel-cloud', function () {
    config()->set('nettt-tools.deployment_target', 'laravel-cloud');

    $detector = new ProjectDetector;

    expect($detector->detectDeploymentTarget())->toBe(DeploymentTarget::LaravelCloud);
});

it('defaults to self-hosted when deployment target is not configured', function () {
    config()->set('nettt-tools.deployment_target', null);
    config()->set('nettt-tools.laravel_cloud.bucket.name', null);
    config()->set('nettt-tools.laravel_cloud.database.url', null);

    $detector = new ProjectDetector;

    expect($detector->detectDeploymentTarget())->toBe(DeploymentTarget::SelfHosted);
});

it('auto-detects laravel cloud when bucket is configured', function () {
    config()->set('nettt-tools.deployment_target', null);
    config()->set('nettt-tools.laravel_cloud.bucket.name', 'my-bucket');

    $detector = new ProjectDetector;

    expect($detector->detectDeploymentTarget())->toBe(DeploymentTarget::LaravelCloud);
});

it('auto-detects laravel cloud when database url is configured', function () {
    config()->set('nettt-tools.deployment_target', null);
    config()->set('nettt-tools.laravel_cloud.bucket.name', null);
    config()->set('nettt-tools.laravel_cloud.database.url', 'mysql://user:pass@host:3306/db');

    $detector = new ProjectDetector;

    expect($detector->detectDeploymentTarget())->toBe(DeploymentTarget::LaravelCloud);
});

it('ignores invalid configured deployment target', function () {
    config()->set('nettt-tools.deployment_target', 'invalid');
    config()->set('nettt-tools.laravel_cloud.bucket.name', null);
    config()->set('nettt-tools.laravel_cloud.database.url', null);

    $detector = new ProjectDetector;

    expect($detector->detectDeploymentTarget())->toBe(DeploymentTarget::SelfHosted);
});

it('has isLaravelProject method that returns boolean', function () {
    $detector = new ProjectDetector;

    expect($detector->isLaravelProject())->toBeBool();
});
