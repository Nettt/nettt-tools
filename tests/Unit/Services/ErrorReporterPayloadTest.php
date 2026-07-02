<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\File;
use Nettt\NetttTools\Jobs\ReportErrorJob;
use Nettt\NetttTools\Services\ErrorReporter;
use Nettt\NetttTools\Services\QueryLogger;
use Nettt\NetttTools\Services\RuntimeContext;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function (): void {
    config()->set('nettt-tools.error_reporter.enabled', true);
    app()['env'] = 'production';
    Bus::fake();
    app(QueryLogger::class)->reset();
});

function latestPayload(): array
{
    $payload = null;

    Bus::assertDispatchedAfterResponse(ReportErrorJob::class, function (ReportErrorJob $job) use (&$payload): bool {
        $payload = $job->payload;

        return true;
    });

    return $payload;
}

it('marks the payload with the current format version', function (): void {
    app(ErrorReporter::class)->report(new RuntimeException('boom'));

    expect(latestPayload()['version'])->toBe(ErrorReporter::PAYLOAD_VERSION);
});

it('includes the http status for http exceptions', function (): void {
    app(ErrorReporter::class)->report(new HttpException(503, 'unavailable'));

    expect(latestPayload()['context']['http_status'])->toBe(503);
});

it('omits the http status for regular exceptions', function (): void {
    app(ErrorReporter::class)->report(new RuntimeException('boom'));

    expect(latestPayload()['context'])->not->toHaveKey('http_status');
});

it('includes the runtime context when a job is running', function (): void {
    app(RuntimeContext::class)->setJob([
        'type' => 'queue',
        'job' => 'App\Jobs\SendInvoiceJob',
        'queue' => 'default',
        'attempts' => 2,
    ]);

    app(ErrorReporter::class)->report(new RuntimeException('boom'));

    expect(latestPayload()['context']['runtime'])->toBe([
        'type' => 'queue',
        'job' => 'App\Jobs\SendInvoiceJob',
        'queue' => 'default',
        'attempts' => 2,
    ]);

    app(RuntimeContext::class)->clearJob();
});

it('uses the configured release commit when set', function (): void {
    config()->set('nettt-tools.error_reporter.release_commit', 'abc1234def5678');

    (new ErrorReporter)->report(new RuntimeException('boom'));

    expect(latestPayload()['context']['git'])->toBe(['commit' => 'abc1234def5678']);
});

it('reads the commit and branch from .git/HEAD when present', function (): void {
    config()->set('nettt-tools.error_reporter.release_commit', null);

    $gitDir = base_path('.git');
    File::ensureDirectoryExists($gitDir.'/refs/heads');
    File::put($gitDir.'/HEAD', "ref: refs/heads/main\n");
    File::put($gitDir.'/refs/heads/main', "0123456789abcdef0123456789abcdef01234567\n");

    try {
        (new ErrorReporter)->report(new RuntimeException('boom'));

        expect(latestPayload()['context']['git'])->toBe([
            'commit' => '0123456789abcdef0123456789abcdef01234567',
            'branch' => 'main',
        ]);
    } finally {
        File::deleteDirectory($gitDir);
    }
});
