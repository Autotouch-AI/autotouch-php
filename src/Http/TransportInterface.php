<?php

declare(strict_types=1);

namespace Autotouch\Http;

use Autotouch\Exception\NetworkException;

/**
 * Minimal HTTP transport abstraction for sending Autotouch API requests.
 */
interface TransportInterface
{
    /**
     * Send an HTTP request and return the raw response.
     *
     * @param array<string, string> $headers
     *
     * @throws NetworkException When a transport or connectivity error occurs.
     */
    public function send(
        string $method,
        string $url,
        array $headers = [],
        ?string $body = null,
        float $timeout = 30.0,
    ): Response;
}
