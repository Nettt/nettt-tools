<?php

declare(strict_types=1);

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Nettt\NetttTools\Jobs\ReportErrorJob;

it('posts to the production endpoint outside local', function (): void {
    app()['env'] = 'production';
    Http::fake([
        'errors.nettt.nl/api/errors' => Http::response(['id' => 1], 201),
    ]);

    (new ReportErrorJob(['message' => 'boom']))->handle();

    Http::assertSent(function ($request): bool {
        return $request->url() === ReportErrorJob::ENDPOINT_PRODUCTION
            && $request['message'] === 'boom';
    });
});

it('posts to the local errors endpoint in the local environment', function (): void {
    app()['env'] = 'local';
    Http::fake([
        'www.errors.test/api/errors' => Http::response(['id' => 1], 201),
    ]);

    (new ReportErrorJob(['message' => 'boom']))->handle();

    Http::assertSent(function ($request): bool {
        return $request->url() === ReportErrorJob::ENDPOINT_LOCAL;
    });
});

it('swallows connection exceptions silently', function (): void {
    Http::fake(fn () => throw new ConnectionException('errors endpoint down'));

    (new ReportErrorJob(['message' => 'boom']))->handle();

    expect(true)->toBeTrue();
});
