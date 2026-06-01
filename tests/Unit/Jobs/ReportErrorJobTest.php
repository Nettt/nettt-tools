<?php

declare(strict_types=1);

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Nettt\NetttTools\Jobs\ReportErrorJob;

it('posts to the errors endpoint', function (): void {
    Http::fake([
        'errors.nettt.nl/api/errors' => Http::response(['id' => 1], 201),
    ]);

    (new ReportErrorJob(['message' => 'boom']))->handle();

    Http::assertSent(function ($request): bool {
        return $request->url() === ReportErrorJob::ENDPOINT
            && $request['message'] === 'boom';
    });
});

it('swallows connection exceptions silently', function (): void {
    Http::fake(fn () => throw new ConnectionException('errors endpoint down'));

    (new ReportErrorJob(['message' => 'boom']))->handle();

    expect(true)->toBeTrue();
});

it('logs an error for a non-2xx response', function (): void {
    Http::fake([
        'errors.nettt.nl/api/errors' => Http::response('err', 502),
    ]);
    Log::spy();

    (new ReportErrorJob(['message' => 'boom']))->handle();

    Log::shouldHaveReceived('error')->once();
});

it('retries a transient connection failure before succeeding', function (): void {
    $calls = 0;
    Http::fake(function () use (&$calls) {
        $calls++;
        if ($calls === 1) {
            throw new ConnectionException('transient');
        }

        return Http::response(['id' => 1], 201);
    });

    (new ReportErrorJob(['message' => 'boom']))->handle();

    expect($calls)->toBe(2);
});
