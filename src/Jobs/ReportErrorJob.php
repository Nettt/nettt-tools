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

    public const ENDPOINT_PRODUCTION = 'https://errors.nettt.nl/api/errors';

    public const ENDPOINT_LOCAL = 'http://www.errors.test/api/errors';

    public const TIMEOUT = 3;

    public int $tries = 1;

    public bool $failOnTimeout = false;

    public function __construct(
        public readonly array $payload,
    ) {}

    public function handle(): void
    {
        $endpoint = $this->endpoint();

        try {
            Http::timeout(self::TIMEOUT)
                ->connectTimeout(self::TIMEOUT)
                ->acceptJson()
                ->asJson()
                ->post($endpoint, $this->payload);
        } catch (Throwable $e) {
            Log::warning('Nettt error reporter failed to send', [
                'endpoint' => $endpoint,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public static function endpoint(): string
    {
        return app()->environment('local') ? self::ENDPOINT_LOCAL : self::ENDPOINT_PRODUCTION;
    }
}
