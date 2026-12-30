<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Tests\Support;

use Closure;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Nettt\NetttTools\Support\McpHttp;
use Nettt\NetttTools\Support\McpKey;
use RuntimeException;

/**
 * Stands in for the Nettt MCP. An answer is an array (the JSON in result.text),
 * a string (a refusal), or a closure that gets the arguments and may return a
 * raw response. A list of answers is used up in order; the last one stays.
 */
final class FakeMcp
{
    public const KEY = 'nmt_testkeytestkeytestkey';

    /** @var list<array{tool: string, arguments: array<string, mixed>}> */
    public array $calls = [];

    /**
     * @param  array<string, list<array|string|Closure>>  $answers
     */
    private function __construct(private array $answers) {}

    /**
     * @param  array<string, list<array|string|Closure>>  $answers  Per tool, without the envoyer- prefix and -tool suffix.
     */
    public static function start(array $answers): self
    {
        putenv(McpKey::ENVIRONMENT_VARIABLE.'='.self::KEY);

        return self::startWithoutKey($answers);
    }

    /**
     * For a Mac that logs in; see FakeLogin for the login itself.
     *
     * @param  array<string, list<array|string|Closure>>  $answers
     */
    public static function startWithoutKey(array $answers): self
    {
        $fake = new self($answers);
        Http::preventStrayRequests();
        Http::fake([
            McpHttp::BASE_URL.'/api/v1/tools/*' => $fake->answer(...),
            McpHttp::BASE_URL.'/api/v1/me' => Http::response(['email' => 'kevin@example.com', 'name' => 'Kevin (Envoyer)']),
        ]);

        return $fake;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function argumentsFor(string $tool): array
    {
        return array_column(array_values(array_filter($this->calls, fn (array $call): bool => $call['tool'] === $tool)), 'arguments');
    }

    /**
     * @return list<string>
     */
    public function tools(): array
    {
        return array_column($this->calls, 'tool');
    }

    private function answer(Request $request): mixed
    {
        $tool = preg_replace('/^envoyer-(.+)-tool$/', '$1', basename((string) parse_url($request->url(), PHP_URL_PATH)));
        $arguments = json_decode($request->body(), true, flags: JSON_THROW_ON_ERROR);
        $this->calls[] = ['tool' => $tool, 'arguments' => $arguments];

        $queue = $this->answers[$tool] ?? throw new RuntimeException("Unexpected call to {$tool}.");
        $answer = count($queue) > 1 ? array_shift($this->answers[$tool]) : $queue[0];

        if ($answer instanceof Closure) {
            $answer = $answer($arguments);
        }

        if (! is_array($answer) && ! is_string($answer)) {
            return $answer;
        }

        return Http::response(['tool' => $tool, 'result' => [
            'text' => is_array($answer) ? json_encode($answer) : $answer,
            'is_error' => is_string($answer),
        ]]);
    }
}
