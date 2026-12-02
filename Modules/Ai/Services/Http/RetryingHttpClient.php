<?php

declare(strict_types=1);

namespace Modules\Ai\Services\Http;

use NeuronAI\HttpClient\HttpClientInterface;
use NeuronAI\HttpClient\HttpRequest;
use NeuronAI\HttpClient\HttpResponse;
use NeuronAI\HttpClient\StreamInterface;

/**
 * A thin decorator around a NeuronAI HttpClientInterface that RETRIES a single
 * failed inference request on transient backend failures (connection timeouts,
 * 502/503/504 from a flapping Ollama-cloud proxy, reset connections, …).
 *
 * Why this is safe: the retry wraps ONE HTTP request() — a single inference step
 * — not the agent's tool loop. A request that fails never produced a tool call,
 * so re-sending the identical request cannot duplicate a side effect. Each step
 * of the loop is its own request(), so a mid-loop blip retries just that step.
 *
 * Bounded on purpose: a SUSTAINED outage should fail reasonably fast with a
 * clear error (surfaced per-lane in the swarm board), not hang through many long
 * retries. So: few attempts, short capped exponential backoff, and only for
 * errors whose text looks transient.
 */
class RetryingHttpClient implements HttpClientInterface
{
    public function __construct(
        private HttpClientInterface $inner,
        private int $maxAttempts = 3,
        private int $baseDelayMs = 400,
        private int $maxDelayMs = 3000,
    ) {
    }

    public function request(HttpRequest $request): HttpResponse
    {
        return $this->withRetry(fn (): HttpResponse => $this->inner->request($request));
    }

    public function stream(HttpRequest $request): StreamInterface
    {
        // A stream can't be retried once bytes have been read, but a connect-time
        // failure (before any byte) throws from stream() itself and is retryable.
        return $this->withRetry(fn (): StreamInterface => $this->inner->stream($request));
    }

    /**
     * @template T
     * @param \Closure():T $op
     * @return T
     */
    private function withRetry(\Closure $op)
    {
        $attempt = 0;
        $lastError = null;

        while ($attempt < $this->maxAttempts) {
            $attempt++;
            try {
                return $op();
            } catch (\Throwable $e) {
                $lastError = $e;
                if ($attempt >= $this->maxAttempts || !$this->isTransient($e)) {
                    throw $e;
                }

                try {
                    \Illuminate\Support\Facades\Log::warning(
                        'AI HTTP transient failure (attempt ' . $attempt . '/' . $this->maxAttempts
                        . '), retrying: ' . $e->getMessage()
                    );
                } catch (\Throwable $ignore) {
                }

                // Capped exponential backoff with a little jitter.
                $delayMs = (int) min($this->baseDelayMs * (2 ** ($attempt - 1)), $this->maxDelayMs);
                $delayMs += random_int(0, 200);
                usleep($delayMs * 1000);
            }
        }

        throw $lastError;
    }

    private function isTransient(\Throwable $e): bool
    {
        $m = \strtolower($e->getMessage());

        $needles = [
            'i/o timeout', 'dial tcp', 'timeout', 'timed out',
            'connection refused', 'could not connect', 'connection reset',
            'connection closed', 'broken pipe', 'temporarily unavailable',
            '502', '503', '504', 'bad gateway', 'gateway timeout',
            'service unavailable', 'eof',
        ];

        foreach ($needles as $needle) {
            if (\strpos($m, $needle) !== false) {
                return true;
            }
        }

        return false;
    }
}
