<?php

declare(strict_types=1);

namespace Autotouch;

use Autotouch\Exception\ApiException;
use Autotouch\Exception\AuthenticationException;
use Autotouch\Exception\AutotouchException;
use Autotouch\Exception\NotFoundException;
use Autotouch\Exception\RateLimitException;
use Autotouch\Exception\ValidationException;
use Autotouch\Http\CurlTransport;
use Autotouch\Http\TransportInterface;
use Autotouch\Resource\Auth;
use Autotouch\Resource\Companies;
use Autotouch\Resource\Leads;
use InvalidArgumentException;
use JsonException;

/**
 * Official PHP client for the Autotouch AI REST API.
 */
final class Client
{
    public const VERSION = '0.1.0';
    public const DEFAULT_BASE_URL = 'https://app.autotouch.ai/api';
    public const DEFAULT_TIMEOUT = 30.0;

    public readonly Auth $auth;
    public readonly Leads $leads;
    public readonly Companies $companies;

    private string $apiKey;
    private string $baseUrl;
    private float $timeout;
    private string $userAgent;
    private TransportInterface $transport;

    public function __construct(
        ?string $apiKey = null,
        ?string $baseUrl = null,
        float $timeout = self::DEFAULT_TIMEOUT,
        ?string $userAgent = null,
        ?TransportInterface $transport = null,
    ) {
        $resolvedKey = $apiKey !== null
            ? trim($apiKey)
            : trim((string) (getenv('AUTOTOUCH_API_KEY') ?: ''));

        if ($resolvedKey === '') {
            throw new AutotouchException(
                'Missing Autotouch API key. Pass $apiKey to Client::__construct() or set the AUTOTOUCH_API_KEY environment variable.'
            );
        }

        if ($timeout <= 0) {
            throw new InvalidArgumentException('Timeout must be a positive number of seconds.');
        }

        $envBaseUrl = getenv('AUTOTOUCH_BASE_URL');
        $rawBaseUrl = $baseUrl !== null
            ? $baseUrl
            : (is_string($envBaseUrl) && trim($envBaseUrl) !== '' ? $envBaseUrl : self::DEFAULT_BASE_URL);

        $resolvedBaseUrl = rtrim(trim($rawBaseUrl), '/');
        if ($resolvedBaseUrl === '') {
            throw new InvalidArgumentException('Base URL must be a non-empty URL.');
        }

        $this->apiKey = $resolvedKey;
        $this->baseUrl = $resolvedBaseUrl;
        $this->timeout = $timeout;
        $this->userAgent = $userAgent !== null && trim($userAgent) !== ''
            ? trim($userAgent)
            : 'autotouch-php/' . self::VERSION;
        $this->transport = $transport ?? new CurlTransport();

        $this->auth = new Auth($this);
        $this->leads = new Leads($this);
        $this->companies = new Companies($this);
    }

    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    public function getTimeout(): float
    {
        return $this->timeout;
    }

    public function getUserAgent(): string
    {
        return $this->userAgent;
    }

    /**
     * Redact sensitive credentials from var_dump() and debug output.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'apiKey' => '***REDACTED***',
            'baseUrl' => $this->baseUrl,
            'timeout' => $this->timeout,
            'userAgent' => $this->userAgent,
        ];
    }

    /**
     * Send an authenticated HTTP request to the Autotouch REST API.
     *
     * @param array<string, mixed>|null $body
     * @param array<string, mixed>      $query
     * @param array<string, string>     $headers
     *
     * @throws ApiException
     * @throws AutotouchException
     */
    public function request(
        string $method,
        string $path,
        ?array $body = null,
        array $query = [],
        array $headers = [],
    ): mixed {
        $url = $this->buildUrl($path, $query);

        $requestHeaders = [
            'Authorization' => 'Bearer ' . $this->apiKey,
            'Accept' => 'application/json',
            'User-Agent' => $this->userAgent,
        ];

        $hasContentType = false;
        foreach ($headers as $name => $value) {
            if (strtolower($name) === 'content-type') {
                $hasContentType = true;
            }
            $requestHeaders[$name] = $value;
        }

        $encodedBody = null;
        if ($body !== null) {
            try {
                $encodedBody = $body === []
                    ? '{}'
                    : json_encode($body, JSON_THROW_ON_ERROR);
            } catch (JsonException $e) {
                throw new AutotouchException(
                    sprintf('Failed to encode request JSON for %s %s: %s', strtoupper($method), $path, $e->getMessage()),
                    0,
                    $e,
                );
            }

            if (!$hasContentType) {
                $requestHeaders['Content-Type'] = 'application/json';
            }
        }

        $response = $this->transport->send(
            strtoupper($method),
            $url,
            $requestHeaders,
            $encodedBody,
            $this->timeout,
        );

        $decodedBody = $this->decodeBody($response->body);

        if ($response->statusCode >= 400) {
            $message = ApiException::extractMessage($response->statusCode, $decodedBody);

            throw match ($response->statusCode) {
                401 => new AuthenticationException($message, $response->statusCode, $decodedBody, $response->headers),
                404 => new NotFoundException($message, $response->statusCode, $decodedBody, $response->headers),
                400, 422 => new ValidationException($message, $response->statusCode, $decodedBody, $response->headers),
                429 => new RateLimitException($message, $response->statusCode, $decodedBody, $response->headers),
                default => new ApiException($message, $response->statusCode, $decodedBody, $response->headers),
            };
        }

        return $decodedBody;
    }

    /**
     * @param array<string, mixed> $query
     */
    private function buildUrl(string $path, array $query): string
    {
        $normalizedPath = str_starts_with($path, '/') ? $path : '/' . $path;
        $url = $this->baseUrl . $normalizedPath;

        if ($query !== []) {
            $filtered = [];
            foreach ($query as $key => $value) {
                if ($value === null) {
                    continue;
                }
                if (is_bool($value)) {
                    $filtered[$key] = $value ? 'true' : 'false';
                } else {
                    $filtered[$key] = $value;
                }
            }

            if ($filtered !== []) {
                $queryString = http_build_query($filtered, '', '&', PHP_QUERY_RFC3986);
                $separator = str_contains($url, '?') ? '&' : '?';
                $url .= $separator . $queryString;
            }
        }

        return $url;
    }

    private function decodeBody(string $rawBody): mixed
    {
        $trimmed = trim($rawBody);
        if ($trimmed === '') {
            return null;
        }

        try {
            return json_decode($trimmed, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $trimmed;
        }
    }
}
