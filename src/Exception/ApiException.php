<?php

declare(strict_types=1);

namespace Autotouch\Exception;

use Throwable;

/**
 * Thrown when the Autotouch API returns an HTTP 4xx or 5xx error response.
 */
class ApiException extends AutotouchException
{
    private int $statusCode;

    /** @var mixed */
    private mixed $responseBody;

    /** @var array<string, string> */
    private array $headers;

    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        string $message,
        int $statusCode,
        mixed $responseBody = null,
        array $headers = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode, $previous);
        $this->statusCode = $statusCode;
        $this->responseBody = $responseBody;
        $this->headers = $headers;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getResponseBody(): mixed
    {
        return $this->responseBody;
    }

    /**
     * @return array<string, string>
     */
    public function getHeaders(): array
    {
        return $this->headers;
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

    /**
     * Extract a human-readable error message from a decoded Autotouch API error payload.
     */
    public static function extractMessage(int $statusCode, mixed $responseBody): string
    {
        if (is_array($responseBody)) {
            if (array_key_exists('detail', $responseBody)) {
                $detail = $responseBody['detail'];

                if (is_string($detail) && trim($detail) !== '') {
                    return trim($detail);
                }

                if (is_array($detail)) {
                    if (array_is_list($detail)) {
                        $messages = [];
                        foreach ($detail as $item) {
                            if (is_array($item) && isset($item['msg']) && is_string($item['msg']) && trim($item['msg']) !== '') {
                                $messages[] = trim($item['msg']);
                            } elseif (is_string($item) && trim($item) !== '') {
                                $messages[] = trim($item);
                            }
                        }
                        if ($messages !== []) {
                            return implode('; ', $messages);
                        }
                    } else {
                        foreach (['message', 'error', 'detail'] as $key) {
                            if (isset($detail[$key]) && is_string($detail[$key]) && trim($detail[$key]) !== '') {
                                return trim($detail[$key]);
                            }
                        }
                    }
                }
            }

            foreach (['message', 'error'] as $key) {
                if (isset($responseBody[$key]) && is_string($responseBody[$key]) && trim($responseBody[$key]) !== '') {
                    return trim($responseBody[$key]);
                }
            }
        } elseif (is_string($responseBody) && trim($responseBody) !== '') {
            return trim($responseBody);
        }

        return sprintf('Request failed with status %d', $statusCode);
    }
}
