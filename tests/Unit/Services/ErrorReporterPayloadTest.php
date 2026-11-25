<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Context;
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

it('reports an error during a request with uploaded files, also nested ones', function (): void {
    $request = Request::create('/nova-api/products', 'POST', ['name' => 'Serum'], [], [
        'image' => UploadedFile::fake()->create('serum.jpg', 3, 'image/jpeg'),
        '__media__' => ['files' => [UploadedFile::fake()->create('flyer.pdf', 5, 'application/pdf')]],
    ]);
    app()->instance('request', $request);

    app(ErrorReporter::class)->report(new ErrorException('Undefined array key "x"'));

    $payload = latestPayload();
    $input = $payload['context']['input'];

    expect(fn () => serialize(new ReportErrorJob($payload)))->not->toThrow(Throwable::class)
        ->and($payload['message'])->toBe('Undefined array key "x"')
        ->and($input['name'])->toBe('Serum')
        ->and($input['image'])->toMatchArray(['file' => 'serum.jpg', 'size' => 3 * 1024, 'mime' => 'image/jpeg'])
        ->and($input['__media__']['files'][0])->toMatchArray(['file' => 'flyer.pdf', 'size' => 5 * 1024, 'mime' => 'application/pdf'])
        ->and($payload['context'])->not->toHaveKey('reporter_warning');
});

it('keeps objects in the log context from breaking the report', function (): void {
    Context::add('callback', fn (): string => 'x');
    Context::add('started', new DateTimeImmutable('2026-11-25T10:00:00+01:00'));

    app(ErrorReporter::class)->report(new RuntimeException('boom'));

    $payload = latestPayload();

    expect(fn () => serialize(new ReportErrorJob($payload)))->not->toThrow(Throwable::class)
        ->and($payload['context']['log_context'])->toMatchArray([
            'callback' => '[Closure]',
            'started' => '2026-11-25T10:00:00+01:00',
        ]);

    Context::flush();
});
