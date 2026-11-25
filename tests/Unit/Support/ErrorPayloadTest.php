<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Nettt\NetttTools\Jobs\ReportErrorJob;
use Nettt\NetttTools\Support\ErrorPayload;

it('describes an uploaded file instead of keeping the object', function (): void {
    $file = UploadedFile::fake()->create('offerte.pdf', 12, 'application/pdf');

    expect(ErrorPayload::sanitize(['upload' => $file]))->toBe([
        'upload' => [
            'file' => 'offerte.pdf',
            'size' => 12 * 1024,
            'mime' => 'application/pdf',
            'error' => UPLOAD_ERR_OK,
        ],
    ]);
});

it('turns closures, resources, enums, dates and arbitrary objects into scalars', function (): void {
    $resource = fopen('php://memory', 'r');

    $sanitized = ErrorPayload::sanitize([
        'closure' => fn (): string => 'x',
        'resource' => $resource,
        'date' => new DateTimeImmutable('2026-11-25T10:00:00+01:00'),
        'object' => new stdClass,
        'infinite' => INF,
        'binary' => "caf\xE9",
    ]);

    fclose($resource);

    expect($sanitized)->toBe([
        'closure' => '[Closure]',
        'resource' => '[resource]',
        'date' => '2026-11-25T10:00:00+01:00',
        'object' => '[object stdClass]',
        'infinite' => 'INF',
        'binary' => 'caf?',
    ]);
});

it('leaves a payload that is already transportable untouched', function (): void {
    $payload = ['message' => 'boom', 'context' => ['input' => ['name' => 'alice']]];

    expect(ErrorPayload::transportable($payload))->toBe($payload);
});

it('drops the input but keeps the error when the payload cannot be serialized', function (): void {
    Log::spy();

    $payload = ErrorPayload::transportable([
        'exception_class' => ErrorException::class,
        'message' => 'Undefined array key "x"',
        'context' => [
            'input' => ['__media__' => ['files' => [UploadedFile::fake()->image('foto.jpg')]]],
            'hostname' => 'vm06',
        ],
    ]);

    expect($payload['exception_class'])->toBe(ErrorException::class)
        ->and($payload['message'])->toBe('Undefined array key "x"')
        ->and($payload['context'])->not->toHaveKey('input')
        ->and($payload['context']['hostname'])->toBe('vm06')
        ->and($payload['context']['reporter_warning'])->toContain('is not allowed')
        ->and(fn () => serialize(new ReportErrorJob($payload)))->not->toThrow(Throwable::class);

    Log::shouldHaveReceived('warning')->once();
});

it('falls back to the bare error when stripping the input is not enough', function (): void {
    $payload = ErrorPayload::transportable([
        'version' => 2,
        'exception_class' => RuntimeException::class,
        'message' => 'boom',
        'line' => 12,
        'stack_trace' => [['closure' => fn (): null => null]],
        'context' => ['input' => ['a' => 'b']],
    ]);

    expect($payload['exception_class'])->toBe(RuntimeException::class)
        ->and($payload['message'])->toBe('boom')
        ->and($payload['line'])->toBe(12)
        ->and($payload['stack_trace'])->toBe([])
        ->and($payload['context'])->toHaveKey('reporter_warning')
        ->and(fn () => serialize(new ReportErrorJob($payload)))->not->toThrow(Throwable::class)
        ->and(json_encode($payload))->toBeString();
});
