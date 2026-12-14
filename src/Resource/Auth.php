<?php

declare(strict_types=1);

namespace Autotouch\Resource;

use Autotouch\Client;

/**
 * Authentication verification endpoints for the Autotouch REST API.
 */
final class Auth
{
    private Client $client;

    public function __construct(Client $client)
    {
        $this->client = $client;
    }

    /**
     * Verify API credentials and inspect granted scopes via GET /auth/check.
     *
     * @return array<string, mixed>
     */
    public function check(): array
    {
        $result = $this->client->request('GET', '/auth/check');

        return is_array($result) ? $result : [];
    }
}
