<?php

declare(strict_types=1);

namespace Autotouch\Tests;

use Autotouch\Exception\ApiException;
use Autotouch\Exception\RateLimitException;
use PHPUnit\Framework\TestCase;

final class ExceptionTest extends TestCase
{
    public function testExtractMessageHandlesAllFormats(): void
    {
        self::assertSame(
            'Invalid token',
            ApiException::extractMessage(401, ['detail' => 'Invalid token']),
        );

        self::assertSame(
            'Field required; Must be a string',
            ApiException::extractMessage(422, [
                'detail' => [
                    ['msg' => 'Field required'],
                    ['msg' => 'Must be a string'],
                ],
            ]),
        );

        self::assertSame(
            'Nested error message',
            ApiException::extractMessage(400, ['detail' => ['message' => 'Nested error message']]),
        );

        self::assertSame(
            'Top-level message',
            ApiException::extractMessage(400, ['message' => 'Top-level message']),
        );

        self::assertSame(
            'Plain text failure',
            ApiException::extractMessage(502, 'Plain text failure'),
        );

        self::assertSame(
            'Request failed with status 503',
            ApiException::extractMessage(503, null),
        );
    }

    public function testApiExceptionHeaderLookupIsCaseInsensitive(): void
    {
        $exc = new ApiException(
            'Bad Request',
            400,
            ['detail' => 'Bad Request'],
            ['X-Request-Id' => 'req_123'],
        );

        self::assertSame('req_123', $exc->getHeader('x-request-id'));
        self::assertNull($exc->getHeader('x-missing'));
    }

    public function testRateLimitExceptionParsesNumericRetryAfter(): void
    {
        $numeric = new RateLimitException('Slow down', 429, null, ['Retry-After' => '30']);
        $nonNumeric = new RateLimitException('Slow down', 429, null, ['Retry-After' => 'Wed, 21 Oct 2026 07:28:00 GMT']);
        $missing = new RateLimitException('Slow down', 429);

        self::assertSame(30, $numeric->getRetryAfter());
        self::assertNull($nonNumeric->getRetryAfter());
        self::assertNull($missing->getRetryAfter());
    }
}
