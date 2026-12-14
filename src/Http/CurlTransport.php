<?php

declare(strict_types=1);

namespace Autotouch\Http;

use Autotouch\Exception\NetworkException;

/**
 * Default cURL-based HTTP transport with zero external Composer dependencies.
 */
final class CurlTransport implements TransportInterface
{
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
        $ch = curl_init($url);
        if ($ch === false) {
            throw new NetworkException(sprintf('Failed to initialize cURL session for %s %s.', strtoupper($method), $url));
        }

        $formattedHeaders = [];
        foreach ($headers as $name => $value) {
            $formattedHeaders[] = sprintf('%s: %s', $name, $value);
        }

        $responseHeaders = [];
        $timeoutMs = max(1, (int) round($timeout * 1000));
        $connectTimeoutMs = min(10000, $timeoutMs);

        $options = [
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_TIMEOUT_MS => $timeoutMs,
            CURLOPT_CONNECTTIMEOUT_MS => $connectTimeoutMs,
            CURLOPT_HTTPHEADER => $formattedHeaders,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $headerLine) use (&$responseHeaders): int {
                $length = strlen($headerLine);
                $colonPos = strpos($headerLine, ':');
                if ($colonPos !== false) {
                    $name = strtolower(trim(substr($headerLine, 0, $colonPos)));
                    $value = trim(substr($headerLine, $colonPos + 1));
                    if ($name !== '') {
                        $responseHeaders[$name] = isset($responseHeaders[$name])
                            ? $responseHeaders[$name] . ', ' . $value
                            : $value;
                    }
                }

                return $length;
            },
        ];

        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = $body;
        }

        curl_setopt_array($ch, $options);

        $rawBody = curl_exec($ch);
        if ($rawBody === false) {
            $errorMessage = curl_error($ch);
            $errorCode = curl_errno($ch);

            throw new NetworkException(
                sprintf('Network error calling %s %s: %s', strtoupper($method), $url, $errorMessage),
                $errorCode,
            );
        }

        $statusCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

        return new Response($statusCode, is_string($rawBody) ? $rawBody : '', $responseHeaders);
    }
}
