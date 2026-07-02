<?php

declare(strict_types=1);

use Nettt\NetttTools\Services\RuntimeContext;

it('returns null when nothing is running', function (): void {
    expect((new RuntimeContext)->current())->toBeNull();
});

it('tracks the running console command', function (): void {
    $context = new RuntimeContext;
    $context->setConsole(['type' => 'console', 'command' => 'app:sync']);

    expect($context->current())->toBe(['type' => 'console', 'command' => 'app:sync']);
});

it('lets a running job take precedence over the console command', function (): void {
    $context = new RuntimeContext;
    $context->setConsole(['type' => 'console', 'command' => 'queue:work']);
    $context->setJob(['type' => 'queue', 'job' => 'App\Jobs\SendInvoiceJob']);

    expect($context->current())->toBe(['type' => 'queue', 'job' => 'App\Jobs\SendInvoiceJob']);
});

it('restores the console context when the job finishes', function (): void {
    $context = new RuntimeContext;
    $context->setConsole(['type' => 'console', 'command' => 'queue:work']);
    $context->setJob(['type' => 'queue', 'job' => 'App\Jobs\SendInvoiceJob']);
    $context->clearJob();

    expect($context->current())->toBe(['type' => 'console', 'command' => 'queue:work']);
});
