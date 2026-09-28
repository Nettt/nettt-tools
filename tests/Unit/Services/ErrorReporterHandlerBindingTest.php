<?php

declare(strict_types=1);

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Support\Facades\Bus;
use Nettt\NetttTools\Jobs\ReportErrorJob;
use Nettt\NetttTools\Tests\ProductionEnvironment;

uses(ProductionEnvironment::class);

beforeEach(function (): void {
    Bus::fake();
});

it('reports through the handler that was bound at boot', function (): void {
    app(ExceptionHandler::class)->report(new RuntimeException('boot boom'));

    Bus::assertDispatchedAfterResponse(ReportErrorJob::class, function (ReportErrorJob $job): bool {
        return $job->payload['message'] === 'boot boom';
    });
});

it('keeps reporting after a package rebinds the exception handler per request, as Nova does', function (): void {
    $this->app->bind(ExceptionHandler::class, fn ($app) => new class($app) extends Handler {});

    app(ExceptionHandler::class)->report(new RuntimeException('nova boom'));

    Bus::assertDispatchedAfterResponse(ReportErrorJob::class, function (ReportErrorJob $job): bool {
        return $job->payload['message'] === 'nova boom';
    });
});
