<?php

declare(strict_types=1);

namespace Autotouch\Tests;

use Autotouch\Exception\NetworkException;
use Autotouch\Http\Response;
use Autotouch\Http\TransportInterface;
use RuntimeException;

final class FakeTransport implements TransportInterface
{
    /** @var list<Response|NetworkException> */
    private array $queue = [];

    /**
     * @var list<array{
     *     method: string,
     *     url: string,
     *     headers: array<string, string>,
     *     body: ?string,
     *     timeout: float,
     * }>
     */
    public array $requests = [];

    public function queueResponse(int $statusCode, mixed $body = null, array $headers = []): void
    {
        $rawBody = match (true) {
            $body === null => '',
            is_string($body) => $body,
            default => json_encode($body, JSON_THROW_ON_ERROR),
        };

        $this->queue[] = new Response($statusCode, $rawBody, $headers);
    }

    public function queueException(NetworkException $exception): void
    {
        $this->queue[] = $exception;
    }

    /**
     * @param array<string, string> $headers
     */
    public function send(
        string $method,
        string $url,
        array $headers = [],
        ?string $body = null,
        float $timeout = 30.0,
    ): Response {
        $this->requests[] = [
            'method' => $method,
            'url' => $url,
            'headers' => $headers,
            'body' => $body,
            'timeout' => $timeout,
        ];

        if ($this->queue === []) {
            throw new RuntimeException(sprintf('FakeTransport queue is empty for %s %s.', $method, $url));
        }

        $next = array_shift($this->queue);
        if ($next instanceof NetworkException) {
            throw $next;
        }

        return $next;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function lastJsonBody(): ?array
    {
        if ($this->requests === []) {
            return null;
        }

        $last = $this->requests[array_key_last($this->requests)];
        if ($last['body'] === null) {
            return null;
        }

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($last['body'], true, 512, JSON_THROW_ON_ERROR);

        return $decoded;
    }
}
