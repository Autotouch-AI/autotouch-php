<?php

declare(strict_types=1);

namespace Autotouch\Tests;

use Autotouch\Client;
use Autotouch\Exception\ApiException;
use Autotouch\Exception\AuthenticationException;
use Autotouch\Exception\AutotouchException;
use Autotouch\Exception\NetworkException;
use Autotouch\Exception\NotFoundException;
use Autotouch\Exception\RateLimitException;
use Autotouch\Exception\ValidationException;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ClientTest extends TestCase
{
    private string|false $originalApiKey;
    private string|false $originalBaseUrl;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalApiKey = getenv('AUTOTOUCH_API_KEY');
        $this->originalBaseUrl = getenv('AUTOTOUCH_BASE_URL');
        putenv('AUTOTOUCH_API_KEY');
        putenv('AUTOTOUCH_BASE_URL');
    }

    protected function tearDown(): void
    {
        if ($this->originalApiKey === false) {
            putenv('AUTOTOUCH_API_KEY');
        } else {
            putenv('AUTOTOUCH_API_KEY=' . $this->originalApiKey);
        }

        if ($this->originalBaseUrl === false) {
            putenv('AUTOTOUCH_BASE_URL');
        } else {
            putenv('AUTOTOUCH_BASE_URL=' . $this->originalBaseUrl);
        }

        parent::tearDown();
    }

    public function testThrowsWhenApiKeyIsMissing(): void
    {
        $this->expectException(AutotouchException::class);
        $this->expectExceptionMessage('AUTOTOUCH_API_KEY');

        new Client();
    }

    public function testReadsApiKeyAndBaseUrlFromEnvironment(): void
    {
        putenv('AUTOTOUCH_API_KEY=env_test_key');
        putenv('AUTOTOUCH_BASE_URL=https://custom.autotouch.example/api/');

        $transport = new FakeTransport();
        $transport->queueResponse(200, ['ok' => true]);

        $client = new Client(transport: $transport);

        self::assertSame('https://custom.autotouch.example/api', $client->getBaseUrl());
        self::assertSame(Client::DEFAULT_TIMEOUT, $client->getTimeout());
        self::assertSame('autotouch-php/' . Client::VERSION, $client->getUserAgent());

        $client->auth->check();

        self::assertCount(1, $transport->requests);
        self::assertSame('Bearer env_test_key', $transport->requests[0]['headers']['Authorization']);
        self::assertSame('https://custom.autotouch.example/api/auth/check', $transport->requests[0]['url']);
    }

    public function testRejectsNonPositiveTimeout(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Client(apiKey: 'test_key', timeout: 0.0);
    }

    public function testRejectsEmptyBaseUrl(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Client(apiKey: 'test_key', baseUrl: '   ');
    }

    public function testDebugInfoRedactsApiKey(): void
    {
        $client = new Client(apiKey: 'super_secret_token', transport: new FakeTransport());
        $debug = $client->__debugInfo();

        self::assertSame('***REDACTED***', $debug['apiKey']);
        self::assertSame(Client::DEFAULT_BASE_URL, $debug['baseUrl']);
    }

    public function testSendsDefaultHeadersAndEncodesQueryAndEmptyBody(): void
    {
        $transport = new FakeTransport();
        $transport->queueResponse(200, ['status' => 'ok']);

        $client = new Client(
            apiKey: 'test_key_123',
            baseUrl: 'https://app.autotouch.ai/api/',
            timeout: 12.5,
            userAgent: 'my-app/1.0',
            transport: $transport,
        );

        $result = $client->request(
            'POST',
            'custom/path',
            [],
            ['flag' => true, 'disabled' => false, 'ignored' => null, 'q' => 'hello world'],
            ['X-Custom' => 'abc'],
        );

        self::assertSame(['status' => 'ok'], $result);
        self::assertCount(1, $transport->requests);

        $req = $transport->requests[0];
        self::assertSame('POST', $req['method']);
        self::assertSame(
            'https://app.autotouch.ai/api/custom/path?flag=true&disabled=false&q=hello%20world',
            $req['url'],
        );
        self::assertSame('Bearer test_key_123', $req['headers']['Authorization']);
        self::assertSame('application/json', $req['headers']['Accept']);
        self::assertSame('application/json', $req['headers']['Content-Type']);
        self::assertSame('my-app/1.0', $req['headers']['User-Agent']);
        self::assertSame('abc', $req['headers']['X-Custom']);
        self::assertSame('{}', $req['body']);
        self::assertSame(12.5, $req['timeout']);
    }

    public function testReturnsNullOnEmptyResponseAndPlainStringOnNonJson(): void
    {
        $transport = new FakeTransport();
        $transport->queueResponse(204, null);
        $transport->queueResponse(200, 'plain text');

        $client = new Client(apiKey: 'test_key', transport: $transport);

        self::assertNull($client->request('DELETE', '/items/1'));
        self::assertSame('plain text', $client->request('GET', '/health'));
    }

    public function testMapsHttp401ToAuthenticationException(): void
    {
        $transport = new FakeTransport();
        $transport->queueResponse(401, ['detail' => 'Invalid API key']);

        $client = new Client(apiKey: 'bad_key', transport: $transport);

        try {
            $client->auth->check();
            self::fail('Expected AuthenticationException.');
        } catch (AuthenticationException $e) {
            self::assertSame(401, $e->getStatusCode());
            self::assertSame('Invalid API key', $e->getMessage());
            self::assertSame(['detail' => 'Invalid API key'], $e->getResponseBody());
        }
    }

    public function testMapsHttp404ToNotFoundException(): void
    {
        $transport = new FakeTransport();
        $transport->queueResponse(404, ['detail' => 'Lead not found']);

        $client = new Client(apiKey: 'test_key', transport: $transport);

        $this->expectException(NotFoundException::class);
        $this->expectExceptionMessage('Lead not found');

        $client->leads->get('missing_id');
    }

    public function testMapsHttp422ToValidationException(): void
    {
        $transport = new FakeTransport();
        $transport->queueResponse(422, [
            'detail' => [
                ['loc' => ['body', 'domain'], 'msg' => 'Extra inputs are not permitted'],
            ],
        ]);

        $client = new Client(apiKey: 'test_key', transport: $transport);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Extra inputs are not permitted');

        $client->request('PATCH', '/companies/comp_1', ['unknown' => true]);
    }

    public function testMapsHttp429ToRateLimitExceptionWithRetryAfter(): void
    {
        $transport = new FakeTransport();
        $transport->queueResponse(
            429,
            ['detail' => 'Too many requests'],
            ['retry-after' => '45'],
        );

        $client = new Client(apiKey: 'test_key', transport: $transport);

        try {
            $client->leads->query();
            self::fail('Expected RateLimitException.');
        } catch (RateLimitException $e) {
            self::assertSame(429, $e->getStatusCode());
            self::assertSame(45, $e->getRetryAfter());
            self::assertSame('Too many requests', $e->getMessage());
        }
    }

    public function testMapsHttp500ToApiException(): void
    {
        $transport = new FakeTransport();
        $transport->queueResponse(500, ['error' => 'Internal server error']);

        $client = new Client(apiKey: 'test_key', transport: $transport);

        try {
            $client->auth->check();
            self::fail('Expected ApiException.');
        } catch (ApiException $e) {
            self::assertSame(500, $e->getStatusCode());
            self::assertSame('Internal server error', $e->getMessage());
        }
    }

    public function testPropagatesNetworkException(): void
    {
        $transport = new FakeTransport();
        $transport->queueException(new NetworkException('Connection timed out'));

        $client = new Client(apiKey: 'test_key', transport: $transport);

        $this->expectException(NetworkException::class);
        $this->expectExceptionMessage('Connection timed out');

        $client->auth->check();
    }
}
