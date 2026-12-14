<?php

declare(strict_types=1);

namespace Autotouch\Tests;

use Autotouch\Client;
use PHPUnit\Framework\TestCase;

final class AuthTest extends TestCase
{
    public function testCheckCallsAuthCheckEndpoint(): void
    {
        $transport = new FakeTransport();
        $transport->queueResponse(200, [
            'authenticated' => true,
            'email' => 'rep@acme.com',
            'granted_scopes' => ['leads:read', 'leads:write', 'companies:read', 'companies:write'],
        ]);

        $client = new Client(apiKey: 'test_key', transport: $transport);
        $auth = $client->auth->check();

        self::assertTrue($auth['authenticated']);
        self::assertSame('rep@acme.com', $auth['email']);
        self::assertCount(1, $transport->requests);
        self::assertSame('GET', $transport->requests[0]['method']);
        self::assertSame('https://app.autotouch.ai/api/auth/check', $transport->requests[0]['url']);
        self::assertNull($transport->requests[0]['body']);
    }
}
