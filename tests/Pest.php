<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Process;
use Nettt\NetttTools\Tests\IntegrationTestCase;
use Nettt\NetttTools\Tests\TestCase;

uses(TestCase::class)->in('Feature', 'Unit');
uses(IntegrationTestCase::class)->in('Integration');

/**
 * A Mac that is not logged in to the Nettt MCP.
 */
function withoutLogin(): void
{
    Process::fake(['*find-generic-password*' => Process::result(exitCode: 44)]);
}
