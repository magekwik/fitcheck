<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Http;

use Magekwik\FitCheck\Http\HttpClient;
use Magekwik\FitCheck\Http\HttpResponse;
use PHPUnit\Framework\Assert;

/**
 * Replays recorded API exchanges (tests/fixtures/http/*.json) in order and records what was sent.
 * Each exchange: {"request": {"method", "url", "headers"?: {...}, "body_contains"?: [...]}, "response": {"status", "body"}}.
 * A request that does not match the next recorded exchange fails the test. No network is used.
 */
final class ReplayHttpClient implements HttpClient
{
    /** @var list<array{method: string, url: string, headers: array<string, string>, body: ?string, proxy: ?string}> */
    public array $sent = [];

    /** @var list<array<string, mixed>> */
    private array $exchanges;

    /**
     * @param list<array<string, mixed>> $exchanges
     */
    public function __construct(array $exchanges)
    {
        $this->exchanges = $exchanges;
    }

    public static function fromFile(string $name): self
    {
        $data = json_decode((string) file_get_contents(__DIR__ . '/../fixtures/http/' . $name . '.json'), true);
        Assert::assertIsArray($data, $name);

        return new self($data['exchanges']);
    }

    public function request(string $method, string $url, array $headers = [], ?string $body = null, ?string $proxy = null): HttpResponse
    {
        $this->sent[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body, 'proxy' => $proxy];
        $next = array_shift($this->exchanges);
        Assert::assertNotNull($next, "Unexpected request: $method $url");
        $expected = $next['request'];
        Assert::assertSame($expected['method'], $method, "method of $url");
        Assert::assertSame($expected['url'], $url);
        foreach ($expected['headers'] ?? [] as $name => $value) {
            Assert::assertSame($value, $headers[$name] ?? null, "header $name of $method $url");
        }
        foreach ($expected['body_contains'] ?? [] as $needle) {
            Assert::assertStringContainsString($needle, (string) $body, "body of $method $url");
        }
        if (array_key_exists('proxy', $expected)) {
            Assert::assertSame($expected['proxy'], $proxy, "proxy of $method $url");
        }
        $response = $next['response'];
        $responseBody = is_string($response['body'] ?? null) ? $response['body'] : (string) json_encode($response['body'] ?? null);

        return new HttpResponse((int) $response['status'], $responseBody);
    }

    public function assertDone(): void
    {
        Assert::assertSame([], $this->exchanges, 'Recorded exchanges that were never requested');
    }
}
