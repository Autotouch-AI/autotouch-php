<?php

declare(strict_types=1);

namespace Autotouch\Exception;

/**
 * Thrown when the Autotouch API rate-limits a request (HTTP 429).
 */
class RateLimitException extends ApiException
{
    public function getRetryAfter(): ?int
    {
        $header = $this->getHeader('retry-after');
        if ($header === null || !ctype_digit(trim($header))) {
            return null;
        }

        return (int) trim($header);
    }
}
