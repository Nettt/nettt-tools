<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

final class NetttTestMailCommand extends Command
{
    protected $signature = 'nettt:test-mail {to=info@nettt.nl}';

    protected $description = 'Send a test mail to verify the mail configuration';

    public function handle(): int
    {
        $to = $this->argument('to');
        $appName = config('app.name');

        $html = "
            <h1>Testmail met HTML en Plain text</h1>
            <p>Dit is een testmail vanuit <strong>{$appName}</strong>.</p>
            <p>Als je deze mail ontvangt, werkt de mailconfiguratie correct.</p>
        ";

        Mail::send([], [], function ($message) use ($to, $appName, $html) {
            $message->to($to)
                ->subject("Testmail - {$appName}")
                ->html($html)
                ->text("Dit is een testmail vanuit {$appName}. Als je deze mail ontvangt, werkt de mailconfiguratie correct.");
        });

        $this->info("Test mail sent to {$to}");

        return self::SUCCESS;
    }
}
