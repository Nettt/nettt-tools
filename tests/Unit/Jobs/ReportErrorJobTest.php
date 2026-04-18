<?php

declare(strict_types=1);

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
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
