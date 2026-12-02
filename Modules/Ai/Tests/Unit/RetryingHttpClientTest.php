<?php

declare(strict_types=1);

namespace Modules\Ai\Tests\Unit;

use Modules\Ai\Services\Http\RetryingHttpClient;
use NeuronAI\HttpClient\HttpClientInterface;
use NeuronAI\HttpClient\HttpRequest;
use NeuronAI\HttpClient\HttpResponse;
use NeuronAI\HttpClient\StreamInterface;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the AI HTTP retry decorator.
 *
 * Proves the resilience contract without any network: transient backend errors
 * (Ollama-cloud 502 / i/o timeout) are retried up to the cap, a success on a
 * later attempt is returned, a non-transient error is NOT retried, and the cap
 * is honoured.
 */
class RetryingHttpClientTest extends TestCase
{
    private function request(): HttpRequest
    {
        return HttpRequest::post('http://localhost:11434/api/chat');
    }

    public function test_retries_transient_then_succeeds(): void
    {
        $inner = new FakeHttpClient([
            new \RuntimeException('HTTP 502 error: dial tcp 34.36.133.15:443: i/o timeout'),
            new \RuntimeException('HTTP 502 error: dial tcp 34.36.133.15:443: i/o timeout'),
            'OK', // third attempt succeeds
        ]);

        $client = new RetryingHttpClient($inner, maxAttempts: 3, baseDelayMs: 1, maxDelayMs: 2);
        $res = $client->request($this->request());

        $this->assertInstanceOf(HttpResponse::class, $res);
        $this->assertSame(3, $inner->calls, 'should have taken 3 attempts');
    }

    public function test_gives_up_after_max_attempts(): void
    {
        $inner = new FakeHttpClient([
            new \RuntimeException('connection refused'),
            new \RuntimeException('connection refused'),
            new \RuntimeException('connection refused'),
            new \RuntimeException('connection refused'),
        ]);

        $client = new RetryingHttpClient($inner, maxAttempts: 3, baseDelayMs: 1, maxDelayMs: 2);

        $this->expectException(\RuntimeException::class);
        try {
            $client->request($this->request());
        } finally {
            $this->assertSame(3, $inner->calls, 'should stop at the attempt cap');
        }
    }

    public function test_does_not_retry_non_transient(): void
    {
        $inner = new FakeHttpClient([
            new \RuntimeException('400 Bad Request: malformed prompt'),
            'OK',
        ]);

        $client = new RetryingHttpClient($inner, maxAttempts: 3, baseDelayMs: 1, maxDelayMs: 2);

        try {
            $client->request($this->request());
            $this->fail('expected the non-transient error to propagate');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Bad Request', $e->getMessage());
        }
        $this->assertSame(1, $inner->calls, 'a non-transient error must not be retried');
    }

    public function test_succeeds_on_first_attempt_without_retry(): void
    {
        $inner = new FakeHttpClient(['OK']);
        $client = new RetryingHttpClient($inner, maxAttempts: 3, baseDelayMs: 1, maxDelayMs: 2);

        $client->request($this->request());
        $this->assertSame(1, $inner->calls);
    }
}

/**
 * A scripted fake: each entry is either a Throwable to throw or a marker string
 * to return as a successful HttpResponse, consumed in order per call.
 */
class FakeHttpClient implements HttpClientInterface
{
    public int $calls = 0;

    /** @param array<int, mixed> $script */
    public function __construct(private array $script)
    {
    }

    public function request(HttpRequest $request): HttpResponse
    {
        $step = $this->script[$this->calls] ?? 'OK';
        $this->calls++;
        if ($step instanceof \Throwable) {
            throw $step;
        }

        return new HttpResponse(statusCode: 200, headers: [], body: '{"ok":true}');
    }

    public function stream(HttpRequest $request): StreamInterface
    {
        throw new \RuntimeException('stream not used in these tests');
    }
}
