<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Bus;
use Illuminate\Validation\ValidationException;
use Nettt\NetttTools\Jobs\ReportErrorJob;
use Nettt\NetttTools\Services\ErrorReporter;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

beforeEach(function (): void {
    config()->set('nettt-tools.error_reporter.enabled', true);
    app()['env'] = 'production';
    Bus::fake();
});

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

it('dispatches in local', function (): void {
    app()['env'] = 'local';

    app(ErrorReporter::class)->report(new RuntimeException('boom'));

    Bus::assertDispatchedAfterResponse(ReportErrorJob::class);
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

it('redacts bcrypt-looking bindings in QueryException', function (): void {
    $e = new Illuminate\Database\QueryException(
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
