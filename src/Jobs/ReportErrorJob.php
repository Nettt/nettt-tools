<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ReportErrorJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public const ENDPOINT = 'https://errors.nettt.nl/api/errors';

    public const TIMEOUT = 3;

    public int $tries = 1;

    public bool $failOnTimeout = false;

    public function __construct(
        public readonly array $payload,
    ) {}

    public function handle(): void
    {
        try {
            $response = Http::timeout(self::TIMEOUT)
                ->connectTimeout(self::TIMEOUT)
                ->retry(2, 100, throw: false)
                ->acceptJson()
                ->asJson()
                ->post(self::ENDPOINT, $this->payload);

            if ($response->failed()) {
                Log::error('Nettt error reporter received a non-2xx response', [
                    'endpoint' => self::ENDPOINT,
                    'status' => $response->status(),
                ]);
            }
        } catch (Throwable $e) {
            Log::warning('Nettt error reporter failed to send', [
                'endpoint' => self::ENDPOINT,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
