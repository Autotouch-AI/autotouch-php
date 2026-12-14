<?php

declare(strict_types=1);

namespace Autotouch\Http;

/**
 * Immutable HTTP response returned by a TransportInterface implementation.
 */
final class Response
{
    public readonly int $statusCode;

    public readonly string $body;

    /** @var array<string, string> */
    public readonly array $headers;

    /**
     * @param array<string, string> $headers
     */
    public function __construct(int $statusCode, string $body, array $headers = [])
    {
        $this->statusCode = $statusCode;
        $this->body = $body;
        $this->headers = $headers;
    }

    public function getHeader(string $name): ?string
    {
        $needle = strtolower($name);
        foreach ($this->headers as $key => $value) {
            if (strtolower($key) === $needle) {
                return $value;
            }
        }

        return null;
    }
}
