<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Support;

use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\Exception\ProcessStartFailedException;

final class Browser
{
    public function open(string $url): bool
    {
        try {
            return Process::timeout(30)->run(['open', $url])->successful();
        } catch (ProcessStartFailedException|ProcessTimedOutException) {
            return false;
        }
    }
}
