<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Process;
use Laravel\Prompts\Prompt;
use Mockery\MockInterface;
use Nettt\NetttTools\Enums\ProjectType;
use Nettt\NetttTools\Services\SyncService;
use Nettt\NetttTools\Strategies\Sync\SelfHostedSyncStrategy;
use Nettt\NetttTools\Strategies\Sync\SyncStrategy;

beforeEach(fn () => Process::fake(['php artisan *:clear' => Process::result()]));

/*
|--------------------------------------------------------------------------
| Structural assertions
|--------------------------------------------------------------------------
*/

it('can be instantiated via container', function () {
    expect(app(SyncService::class))->toBeInstanceOf(SyncService::class);
});

it('uses sync strategy via constructor injection', function () {
    $reflection = new ReflectionClass(SyncService::class);
    $params = $reflection->getConstructor()->getParameters();

    expect($params)->toHaveCount(1);
    expect($params[0]->getType()->getName())->toBe(SyncStrategy::class);
});

it('self hosted strategy implements the full sync contract', function () {
    $interface = new ReflectionClass(SyncStrategy::class);
    $impl = new ReflectionClass(SelfHostedSyncStrategy::class);

    foreach ($interface->getMethods() as $method) {
        expect($impl->hasMethod($method->getName()))
            ->toBeTrue("SelfHostedSyncStrategy is missing {$method->getName()}");
    }
});

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

/** @return array<int, string> */
function enter(): array
{
    return ["\n"];
}

/** @return array<int, string> */
function yes(): array
{
    return ['y', "\n"];
}

/** @return array<int, string> */
function no(): array
{
    return ['n', "\n"];
}

/** @return array<int, string> */
function type(string $value): array
{
    return [...str_split($value), "\n"];
}

function happyStrategy(): MockInterface
{
    $strategy = Mockery::mock(SyncStrategy::class);
    $strategy->shouldReceive('validateConnection')->andReturn(true)->byDefault();
    $strategy->shouldReceive('localDatabaseExists')->andReturn(true)->byDefault();
    $strategy->shouldReceive('remoteDatabaseExists')->andReturn(true)->byDefault();
    $strategy->shouldReceive('missingLocalPaths')->andReturn([])->byDefault();
    $strategy->shouldReceive('missingRemotePaths')->andReturn([])->byDefault();
    $strategy->shouldReceive('missingLocalContentPaths')->andReturn([])->byDefault();
    $strategy->shouldReceive('missingRemoteContentPaths')->andReturn([])->byDefault();

    return $strategy;
}

/*
|--------------------------------------------------------------------------
| Pull — Laravel
|--------------------------------------------------------------------------
*/

it('pull cancels when the user does not confirm', function () {
    $strategy = happyStrategy();
    $strategy->shouldNotReceive('pullDatabase');
    $strategy->shouldNotReceive('pullAssets');

    Prompt::fake(no());

    $result = (new SyncService($strategy))->pull(ProjectType::Laravel);

    expect($result)->toBe(0);
    Prompt::assertOutputContains('Pull cancelled.');
});

it('pull runs database and files when both selected', function () {
    $strategy = happyStrategy();
    $strategy->shouldReceive('pullDatabase')->once()->andReturn(0);
    $strategy->shouldReceive('pullAssets')->once()->with(ProjectType::Laravel)->andReturn(0);

    Prompt::fake([
        ...yes(), // are you sure
        ...yes(), // database
        ...yes(), // files
    ]);

    expect((new SyncService($strategy))->pull(ProjectType::Laravel))->toBe(0);
});

it('pull skips database when user says no to DB', function () {
    $strategy = happyStrategy();
    $strategy->shouldNotReceive('pullDatabase');
    $strategy->shouldReceive('pullAssets')->once()->andReturn(0);

    Prompt::fake([
        ...yes(),
        ...no(),
        ...yes(),
    ]);

    expect((new SyncService($strategy))->pull(ProjectType::Laravel))->toBe(0);
});

it('pull cancels when nothing is selected', function () {
    $strategy = happyStrategy();
    $strategy->shouldNotReceive('pullDatabase');
    $strategy->shouldNotReceive('pullAssets');

    Prompt::fake([
        ...yes(),
        ...no(),
        ...no(),
    ]);

    expect((new SyncService($strategy))->pull(ProjectType::Laravel))->toBe(0);
    Prompt::assertOutputContains('Nothing selected.');
});

it('pull stops before syncing when remote database is missing', function () {
    $strategy = happyStrategy();
    $strategy->shouldReceive('remoteDatabaseExists')->andReturn(false);
    $strategy->shouldNotReceive('pullDatabase');
    $strategy->shouldNotReceive('pullAssets');

    Prompt::fake([
        ...yes(),
        ...yes(),
        ...no(),
    ]);

    expect((new SyncService($strategy))->pull(ProjectType::Laravel))->toBe(1);
    Prompt::assertOutputContains('Remote database not found.');
});

it('pull stops before syncing when local database is missing', function () {
    $strategy = happyStrategy();
    $strategy->shouldReceive('localDatabaseExists')->andReturn(false);
    $strategy->shouldNotReceive('pullDatabase');

    Prompt::fake([
        ...yes(),
        ...yes(),
        ...no(),
    ]);

    expect((new SyncService($strategy))->pull(ProjectType::Laravel))->toBe(1);
    Prompt::assertOutputContains('Local database');
});

it('pull stops before syncing when remote files are missing', function () {
    $strategy = happyStrategy();
    $strategy->shouldReceive('missingRemotePaths')->andReturn(['storage/app/public']);
    $strategy->shouldNotReceive('pullAssets');

    Prompt::fake([
        ...yes(),
        ...no(),
        ...yes(),
    ]);

    expect((new SyncService($strategy))->pull(ProjectType::Laravel))->toBe(1);
    Prompt::assertOutputContains('Missing on remote: storage/app/public');
});

it('pull stops with a clear error when database sync fails', function () {
    $strategy = happyStrategy();
    $strategy->shouldReceive('pullDatabase')->once()->andReturn(1);
    $strategy->shouldNotReceive('pullAssets');

    Prompt::fake([
        ...yes(),
        ...yes(),
        ...yes(),
    ]);

    expect((new SyncService($strategy))->pull(ProjectType::Laravel))->toBe(1);
    Prompt::assertOutputContains('Failed to pull database.');
});

/*
|--------------------------------------------------------------------------
| Pull — Statamic
|--------------------------------------------------------------------------
*/

it('pull on Statamic skips the database question and uses flat-file content', function () {
    $strategy = happyStrategy();
    $strategy->shouldNotReceive('pullDatabase');
    $strategy->shouldReceive('pullStatamicContent')->once()->andReturn(0);
    $strategy->shouldReceive('pullAssets')->once()->with(ProjectType::Statamic)->andReturn(0);

    Prompt::fake([
        ...yes(), // are you sure
        ...yes(), // flat-file content
        ...yes(), // files
    ]);

    expect((new SyncService($strategy))->pull(ProjectType::Statamic))->toBe(0);
});

it('pull on Statamic stops with a clear error when content sync fails', function () {
    $strategy = happyStrategy();
    $strategy->shouldReceive('pullStatamicContent')->once()->andReturn(1);
    $strategy->shouldNotReceive('pullAssets');

    Prompt::fake([
        ...yes(),
        ...yes(),
        ...no(),
    ]);

    expect((new SyncService($strategy))->pull(ProjectType::Statamic))->toBe(1);
    Prompt::assertOutputContains('Pull stopped: flat-file content sync failed.');
});

it('pull on Statamic checks remote content paths when content sync is selected', function () {
    $strategy = happyStrategy();
    $strategy->shouldReceive('missingRemoteContentPaths')->andReturn(['content']);
    $strategy->shouldNotReceive('pullStatamicContent');

    Prompt::fake([
        ...yes(),
        ...yes(),
        ...no(),
    ]);

    expect((new SyncService($strategy))->pull(ProjectType::Statamic))->toBe(1);
    Prompt::assertOutputContains('Missing on remote: content');
});

/*
|--------------------------------------------------------------------------
| Pull — direct (non-interactive)
|--------------------------------------------------------------------------
*/

it('pullDirect runs the selected targets without any prompts', function () {
    Prompt::fake();

    $strategy = happyStrategy();
    $strategy->shouldReceive('pullDatabase')->once()->andReturn(0);
    $strategy->shouldReceive('pullAssets')->once()->with(ProjectType::Laravel)->andReturn(0);

    $choices = ['database' => true, 'content' => false, 'files' => true];

    expect((new SyncService($strategy))->pullDirect(ProjectType::Laravel, $choices))->toBe(0);
});

it('pullDirect cancels when nothing is selected', function () {
    Prompt::fake();

    $strategy = happyStrategy();
    $strategy->shouldNotReceive('pullDatabase');
    $strategy->shouldNotReceive('pullAssets');

    $choices = ['database' => false, 'content' => false, 'files' => false];

    expect((new SyncService($strategy))->pullDirect(ProjectType::Laravel, $choices))->toBe(0);
    Prompt::assertOutputContains('Nothing selected.');
});

it('pullDirect stops on failed preflight without syncing', function () {
    Prompt::fake();

    $strategy = happyStrategy();
    $strategy->shouldReceive('remoteDatabaseExists')->andReturn(false);
    $strategy->shouldNotReceive('pullDatabase');

    $choices = ['database' => true, 'content' => false, 'files' => false];

    expect((new SyncService($strategy))->pullDirect(ProjectType::Laravel, $choices))->toBe(1);
    Prompt::assertOutputContains('Remote database not found.');
});

it('pullDirect pulls Statamic flat-file content', function () {
    Prompt::fake();

    $strategy = happyStrategy();
    $strategy->shouldReceive('pullStatamicContent')->once()->andReturn(0);
    $strategy->shouldNotReceive('pullDatabase');

    $choices = ['database' => false, 'content' => true, 'files' => false];

    expect((new SyncService($strategy))->pullDirect(ProjectType::Statamic, $choices))->toBe(0);
});

/*
|--------------------------------------------------------------------------
| Push — CONFIRM gate
|--------------------------------------------------------------------------
*/

it('push cancels when the user does not type CONFIRM', function () {
    $strategy = happyStrategy();
    $strategy->shouldNotReceive('pushDatabase');
    $strategy->shouldNotReceive('pushAssets');

    Prompt::fake(type('confirm')); // lowercase — must fail

    expect((new SyncService($strategy))->push(ProjectType::Laravel))->toBe(0);
    Prompt::assertOutputContains('Push cancelled.');
});

it('push cancels on empty CONFIRM input', function () {
    $strategy = happyStrategy();
    $strategy->shouldNotReceive('pushDatabase');
    $strategy->shouldNotReceive('pushAssets');

    Prompt::fake(enter());

    expect((new SyncService($strategy))->push(ProjectType::Laravel))->toBe(0);
    Prompt::assertOutputContains('Push cancelled.');
});

it('push proceeds when CONFIRM is typed exactly', function () {
    $strategy = happyStrategy();
    $strategy->shouldReceive('pushDatabase')->once()->andReturn(0);
    $strategy->shouldReceive('pushAssets')->once()->with(ProjectType::Laravel)->andReturn(0);

    Prompt::fake([
        ...type('CONFIRM'),
        ...yes(),
        ...yes(),
    ]);

    expect((new SyncService($strategy))->push(ProjectType::Laravel))->toBe(0);
});

it('push stops when local database is missing', function () {
    $strategy = happyStrategy();
    $strategy->shouldReceive('localDatabaseExists')->andReturn(false);
    $strategy->shouldNotReceive('pushDatabase');
    $strategy->shouldNotReceive('pushAssets');

    Prompt::fake([
        ...type('CONFIRM'),
        ...yes(),
        ...no(),
    ]);

    expect((new SyncService($strategy))->push(ProjectType::Laravel))->toBe(1);
    Prompt::assertOutputContains('Nothing to push');
});

it('push stops when local files are missing', function () {
    $strategy = happyStrategy();
    $strategy->shouldReceive('missingLocalPaths')->andReturn(['storage/app/public']);
    $strategy->shouldNotReceive('pushAssets');

    Prompt::fake([
        ...type('CONFIRM'),
        ...no(),
        ...yes(),
    ]);

    expect((new SyncService($strategy))->push(ProjectType::Laravel))->toBe(1);
    Prompt::assertOutputContains('Missing locally: storage/app/public');
});

it('push stops with a clear error when file sync fails', function () {
    $strategy = happyStrategy();
    $strategy->shouldReceive('pushAssets')->once()->andReturn(1);

    Prompt::fake([
        ...type('CONFIRM'),
        ...no(),
        ...yes(),
    ]);

    expect((new SyncService($strategy))->push(ProjectType::Laravel))->toBe(1);
    Prompt::assertOutputContains('Push stopped: file sync failed.');
});

/*
|--------------------------------------------------------------------------
| Push — Statamic
|--------------------------------------------------------------------------
*/

it('push on Statamic skips the database question', function () {
    $strategy = happyStrategy();
    $strategy->shouldNotReceive('pushDatabase');
    $strategy->shouldReceive('pushStatamicContent')->once()->andReturn(0);
    $strategy->shouldReceive('pushAssets')->once()->with(ProjectType::Statamic)->andReturn(0);

    Prompt::fake([
        ...type('CONFIRM'),
        ...yes(), // flat-file content
        ...yes(), // files
    ]);

    expect((new SyncService($strategy))->push(ProjectType::Statamic))->toBe(0);
});
