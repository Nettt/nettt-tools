<?php

declare(strict_types=1);

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Nettt\NetttTools\Jobs\ReportErrorJob;
use Nettt\NetttTools\Services\ErrorReporter;
use Nettt\NetttTools\Services\QueryLogger;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

beforeEach(function (): void {
    config()->set('nettt-tools.error_reporter.enabled', true);
    app()['env'] = 'production';
    Bus::fake();
    app(QueryLogger::class)->reset();
});

function fakeConnection(): object
{
    return new class
    {
        public function getName(): string
        {
            return 'mysql';
        }
    };
}

it('dispatches a job for a reportable exception', function (): void {
    app(ErrorReporter::class)->report(new RuntimeException('boom'));

    Bus::assertDispatchedAfterResponse(ReportErrorJob::class, function (ReportErrorJob $job): bool {
        return $job->payload['exception_class'] === RuntimeException::class
            && $job->payload['message'] === 'boom'
            && $job->payload['environment'] === 'production';
    });
});

it('does not dispatch when disabled', function (): void {
    config()->set('nettt-tools.error_reporter.enabled', false);

    app(ErrorReporter::class)->report(new RuntimeException('boom'));

    Bus::assertNotDispatched(ReportErrorJob::class);
});

it('does not dispatch in unsupported environments', function (): void {
    app()['env'] = 'testing';

    app(ErrorReporter::class)->report(new RuntimeException('boom'));

    Bus::assertNotDispatched(ReportErrorJob::class);
});

it('dispatches in staging', function (): void {
    app()['env'] = 'staging';

    app(ErrorReporter::class)->report(new RuntimeException('boom'));

    Bus::assertDispatchedAfterResponse(ReportErrorJob::class);
});

it('does not dispatch in local', function (): void {
    app()['env'] = 'local';

    app(ErrorReporter::class)->report(new RuntimeException('boom'));

    Bus::assertNotDispatched(ReportErrorJob::class);
});

it('dispatches in local when local opt-in is enabled', function (): void {
    app()['env'] = 'local';
    config()->set('nettt-tools.error_reporter.local_enabled', true);

    app(ErrorReporter::class)->report(new RuntimeException('boom'));

    Bus::assertDispatchedAfterResponse(ReportErrorJob::class);
});

it('dispatches a reportable exception only once', function (): void {
    $e = new RuntimeException('boom');

    app(ErrorReporter::class)->report($e);
    app(ErrorReporter::class)->report($e);

    Bus::assertDispatchedAfterResponseTimes(ReportErrorJob::class, 1);
});

it('dispatches server-side http exceptions', function (): void {
    app(ErrorReporter::class)->report(new HttpException(500, 'server boom'));

    Bus::assertDispatchedAfterResponse(ReportErrorJob::class);
});

it('dispatches payload-too-large (413) exceptions', function (): void {
    app(ErrorReporter::class)->report(new PostTooLargeException);

    Bus::assertDispatchedAfterResponse(ReportErrorJob::class);
});

it('does not dispatch client-side http exceptions', function (): void {
    app(ErrorReporter::class)->report(new HttpException(403, 'forbidden'));

    Bus::assertNotDispatched(ReportErrorJob::class);
});

it('reports a fatal error synchronously', function (): void {
    Http::fake(['errors.nettt.nl/*' => Http::response(['id' => 1], 201)]);

    app(ErrorReporter::class)->reportFatalNow([
        'type' => E_ERROR,
        'message' => 'Allowed memory size of 134217728 bytes exhausted',
        'file' => '/app/Foo.php',
        'line' => 42,
    ]);

    Http::assertSent(function ($request): bool {
        return $request->url() === ReportErrorJob::ENDPOINT
            && $request['exception_class'] === 'FatalError (E_ERROR)'
            && ($request['context']['fatal'] ?? null) === true;
    });
});

it('reports a fatal error only once', function (): void {
    Http::fake(['errors.nettt.nl/*' => Http::response(['id' => 1], 201)]);

    $error = ['type' => E_ERROR, 'message' => 'oom', 'file' => '/app/Foo.php', 'line' => 42];
    app(ErrorReporter::class)->reportFatalNow($error);
    app(ErrorReporter::class)->reportFatalNow($error);

    Http::assertSentCount(1);
});

it('ignores non-fatal error types', function (): void {
    Http::fake();

    app(ErrorReporter::class)->reportFatalNow([
        'type' => E_WARNING,
        'message' => 'just a warning',
        'file' => '/app/Foo.php',
        'line' => 1,
    ]);

    Http::assertNothingSent();
});

it('does not report fatal errors in unsupported environments', function (): void {
    app()['env'] = 'testing';
    Http::fake();

    app(ErrorReporter::class)->reportFatalNow([
        'type' => E_ERROR,
        'message' => 'oom',
        'file' => '/app/Foo.php',
        'line' => 1,
    ]);

    Http::assertNothingSent();
});

it('does not dispatch hardcoded ignored exceptions', function (): void {
    app(ErrorReporter::class)->report(new NotFoundHttpException('missing'));

    Bus::assertNotDispatched(ReportErrorJob::class);
});

it('ignores subclasses of ignored exception classes', function (): void {
    app(ErrorReporter::class)->report(ValidationException::withMessages(['field' => 'invalid']));

    Bus::assertNotDispatched(ReportErrorJob::class);
});

it('redacts sensitive keys from input', function (): void {
    request()->merge([
        'username' => 'alice',
        'password' => 'supersecret',
        'nested' => ['token' => 'abc', 'safe' => 'ok'],
    ]);

    app(ErrorReporter::class)->report(new RuntimeException('boom'));

    Bus::assertDispatchedAfterResponse(ReportErrorJob::class, function (ReportErrorJob $job): bool {
        $input = $job->payload['context']['input'];

        return $input['username'] === 'alice'
            && $input['password'] === '[REDACTED]'
            && $input['nested']['token'] === '[REDACTED]'
            && $input['nested']['safe'] === 'ok';
    });
});

it('includes a stack trace array', function (): void {
    app(ErrorReporter::class)->report(new RuntimeException('boom'));

    Bus::assertDispatchedAfterResponse(ReportErrorJob::class, function (ReportErrorJob $job): bool {
        return is_array($job->payload['stack_trace'])
            && $job->payload['stack_trace'] !== [];
    });
});

it('whitelists only safe headers and drops cookies and auth', function (): void {
    request()->headers->set('accept-language', 'nl-NL');
    request()->headers->set('cookie', 'session=abc');
    request()->headers->set('authorization', 'Bearer secret');

    app(ErrorReporter::class)->report(new RuntimeException('boom'));

    Bus::assertDispatchedAfterResponse(ReportErrorJob::class, function (ReportErrorJob $job): bool {
        $headers = $job->payload['context']['headers'] ?? [];

        return ($headers['accept-language'] ?? null) === 'nl-NL'
            && ! array_key_exists('cookie', $headers)
            && ! array_key_exists('authorization', $headers);
    });
});

it('includes hostname and memory info', function (): void {
    app(ErrorReporter::class)->report(new RuntimeException('boom'));

    Bus::assertDispatchedAfterResponse(ReportErrorJob::class, function (ReportErrorJob $job): bool {
        return is_string($job->payload['context']['hostname'] ?? null)
            && is_numeric($job->payload['context']['memory_peak_mb'] ?? null);
    });
});

it('includes collected queries in context', function (): void {
    $logger = app(QueryLogger::class);
    $logger->reset();
    $logger->record(new QueryExecuted(
        'select * from users where id = ?',
        [1],
        1.23,
        fakeConnection(),
    ));
    $logger->record(new QueryExecuted(
        'select * from roles',
        [],
        0.45,
        fakeConnection(),
    ));

    app(ErrorReporter::class)->report(new RuntimeException('boom'));

    Bus::assertDispatchedAfterResponse(ReportErrorJob::class, function (ReportErrorJob $job): bool {
        $queries = $job->payload['context']['queries'] ?? null;

        return is_array($queries)
            && count($queries) === 2
            && $queries[0]['sql'] === 'select * from users where id = ?'
            && $queries[0]['bindings'] === [1]
            && $queries[1]['sql'] === 'select * from roles';
    });
});

it('redacts bcrypt-looking bindings in the QueryLogger', function (): void {
    $logger = app(QueryLogger::class);
    $logger->reset();
    $logger->record(new QueryExecuted(
        'insert into users (password) values (?)',
        ['$2y$10$abcdefghijklmnopqrstuvwxyz'],
        0.1,
        fakeConnection(),
    ));

    expect($logger->all()[0]['bindings'][0])->toBe('[REDACTED]');
});

it('caps the query buffer at MAX_QUERIES', function (): void {
    $logger = app(QueryLogger::class);
    $logger->reset();
    for ($i = 0; $i < QueryLogger::MAX_QUERIES + 10; $i++) {
        $logger->record(new QueryExecuted('select '.$i, [], 0.0, fakeConnection()));
    }

    expect($logger->all())->toHaveCount(QueryLogger::MAX_QUERIES);
    expect($logger->all()[0]['sql'])->toBe('select 10');
});

it('redacts bcrypt-looking bindings in QueryException', function (): void {
    $e = new QueryException(
        'mysql',
        'insert into users (password) values (?)',
        ['$2y$10$abcdefghijklmnopqrstuvwxyz'],
        new RuntimeException('duplicate key'),
    );

    app(ErrorReporter::class)->report($e);

    Bus::assertDispatchedAfterResponse(ReportErrorJob::class, function (ReportErrorJob $job): bool {
        $query = $job->payload['context']['query'] ?? null;

        return is_array($query)
            && ($query['bindings'][0] ?? null) === '[REDACTED]';
    });
});
