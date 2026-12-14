<?php

declare(strict_types=1);

namespace Autotouch\Tests;

use Autotouch\Client;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class LeadsTest extends TestCase
{
    public function testCreateLeadStripsNullsAndPostsToLeadsEndpoint(): void
    {
        $transport = new FakeTransport();
        $transport->queueResponse(201, [
            'id' => 'lead_123',
            'first_name' => 'Alex',
            'last_name' => 'Rivera',
            'email' => 'alex@acme.com',
        ]);

        $client = new Client(apiKey: 'test_key', transport: $transport);
        $lead = $client->leads->create([
            'email' => 'alex@acme.com',
            'first_name' => 'Alex',
            'last_name' => 'Rivera',
            'title' => 'VP of Sales',
            'notes' => null,
        ]);

        self::assertSame('lead_123', $lead['id']);
        self::assertSame('POST', $transport->requests[0]['method']);
        self::assertSame('https://app.autotouch.ai/api/leads/', $transport->requests[0]['url']);
        self::assertSame([
            'email' => 'alex@acme.com',
            'first_name' => 'Alex',
            'last_name' => 'Rivera',
            'title' => 'VP of Sales',
        ], $transport->lastJsonBody());
    }

    public function testGetLeadUrlEncodesId(): void
    {
        $transport = new FakeTransport();
        $transport->queueResponse(200, ['id' => 'lead/abc 1']);

        $client = new Client(apiKey: 'test_key', transport: $transport);
        $lead = $client->leads->get(' lead/abc 1 ');

        self::assertSame('lead/abc 1', $lead['id']);
        self::assertSame('GET', $transport->requests[0]['method']);
        self::assertSame('https://app.autotouch.ai/api/leads/lead%2Fabc%201', $transport->requests[0]['url']);
    }

    public function testGetLeadRejectsEmptyId(): void
    {
        $client = new Client(apiKey: 'test_key', transport: new FakeTransport());

        $this->expectException(InvalidArgumentException::class);
        $client->leads->get('   ');
    }

    public function testUpdateLeadSendsScalarProfileFieldsViaPut(): void
    {
        $transport = new FakeTransport();
        $transport->queueResponse(200, ['id' => 'lead_123', 'title' => 'SVP of Sales']);

        $client = new Client(apiKey: 'test_key', transport: $transport);
        $updated = $client->leads->update('lead_123', [
            'title' => 'SVP of Sales',
            'lead_status' => 'qualified',
            'notes' => null,
        ]);

        self::assertSame('SVP of Sales', $updated['title']);
        self::assertSame('PUT', $transport->requests[0]['method']);
        self::assertSame('https://app.autotouch.ai/api/leads/lead_123', $transport->requests[0]['url']);
        self::assertSame([
            'title' => 'SVP of Sales',
            'lead_status' => 'qualified',
        ], $transport->lastJsonBody());
    }

    public function testUpdateLeadRejectsContactChannelFields(): void
    {
        $client = new Client(apiKey: 'test_key', transport: new FakeTransport());

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('upsertContactChannels');

        $client->leads->update('lead_123', ['email' => 'new@acme.com']);
    }

    public function testUpsertContactChannelsPostsToContactChannelsEndpoint(): void
    {
        $transport = new FakeTransport();
        $transport->queueResponse(200, [
            'lead' => [
                'id' => 'lead_123',
                'email_addresses' => [
                    ['address' => 'alex@acme.com'],
                    ['address' => 'alex.rivera@acme.com'],
                ],
            ],
        ]);

        $client = new Client(apiKey: 'test_key', transport: $transport);
        $result = $client->leads->upsertContactChannels('lead_123', [
            'emails' => ['alex.rivera@acme.com'],
            'phones' => ['+1-555-0100'],
        ]);

        self::assertSame('lead_123', $result['lead']['id']);
        self::assertSame('POST', $transport->requests[0]['method']);
        self::assertSame('https://app.autotouch.ai/api/leads/lead_123/contact-channels', $transport->requests[0]['url']);
        self::assertSame([
            'emails' => ['alex.rivera@acme.com'],
            'phones' => ['+1-555-0100'],
        ], $transport->lastJsonBody());
    }

    public function testUpsertContactChannelsRequiresAtLeastOneChannel(): void
    {
        $client = new Client(apiKey: 'test_key', transport: new FakeTransport());

        $this->expectException(InvalidArgumentException::class);
        $client->leads->upsertContactChannels('lead_123', []);
    }

    public function testUpsertContactChannelsRejectsConflictingEmailKeys(): void
    {
        $client = new Client(apiKey: 'test_key', transport: new FakeTransport());

        $this->expectException(InvalidArgumentException::class);
        $client->leads->upsertContactChannels('lead_123', [
            'emails' => ['a@acme.com'],
            'email_addresses' => [['address' => 'b@acme.com']],
        ]);
    }

    public function testQueryLeadsBuildsPaginationAndFilters(): void
    {
        $transport = new FakeTransport();
        $transport->queueResponse(200, [
            'leads' => [
                [
                    'id' => 'lead_1',
                    'email_addresses' => [['address' => 'alex@acme.com']],
                ],
            ],
            'has_more' => false,
        ]);

        $client = new Client(apiKey: 'test_key', transport: $transport);
        $page = $client->leads->query([
            'search' => 'acme.com',
            'limit' => 50,
            'cursor' => 'cur_1',
            'include_count' => true,
        ]);

        self::assertCount(1, $page['leads']);
        self::assertSame('POST', $transport->requests[0]['method']);
        self::assertSame('https://app.autotouch.ai/api/leads/query', $transport->requests[0]['url']);
        self::assertSame([
            'search' => 'acme.com',
            'include_count' => true,
            'pagination' => [
                'limit' => 50,
                'cursor' => 'cur_1',
            ],
        ], $transport->lastJsonBody());
    }

    public function testQueryLeadsRejectsInvalidLimit(): void
    {
        $client = new Client(apiKey: 'test_key', transport: new FakeTransport());

        $this->expectException(InvalidArgumentException::class);
        $client->leads->query(['limit' => 0]);
    }

    public function testUpsertByEmailMatchesEmailAddressesArrayAndUpdatesScalarFields(): void
    {
        $transport = new FakeTransport();
        $transport->queueResponse(200, [
            'leads' => [
                [
                    'id' => 'lead_existing',
                    'email_addresses' => [
                        ['address' => 'ALEX@ACME.COM', 'primary' => true],
                    ],
                ],
            ],
        ]);
        $transport->queueResponse(200, [
            'id' => 'lead_existing',
            'title' => 'CRO',
        ]);

        $client = new Client(apiKey: 'test_key', transport: $transport);
        $result = $client->leads->upsertByEmail('alex@acme.com', [
            'title' => 'CRO',
            'phone_number' => '+1-555-0100',
        ]);

        self::assertSame('lead_existing', $result['id']);
        self::assertSame('CRO', $result['title']);
        self::assertCount(2, $transport->requests);
        self::assertSame('POST', $transport->requests[0]['method']);
        self::assertSame('https://app.autotouch.ai/api/leads/query', $transport->requests[0]['url']);
        self::assertSame('PUT', $transport->requests[1]['method']);
        self::assertSame('https://app.autotouch.ai/api/leads/lead_existing', $transport->requests[1]['url']);
        self::assertSame(['title' => 'CRO'], $transport->lastJsonBody());
    }

    public function testUpsertByEmailReturnsExistingLeadWhenNoScalarUpdatesGiven(): void
    {
        $transport = new FakeTransport();
        $transport->queueResponse(200, [
            'leads' => [
                [
                    'id' => 'lead_existing',
                    'email' => 'alex@acme.com',
                    'title' => 'VP Sales',
                ],
            ],
        ]);

        $client = new Client(apiKey: 'test_key', transport: $transport);
        $result = $client->leads->upsertByEmail('alex@acme.com');

        self::assertSame('lead_existing', $result['id']);
        self::assertCount(1, $transport->requests);
    }

    public function testUpsertByEmailCreatesLeadWhenUnmatched(): void
    {
        $transport = new FakeTransport();
        $transport->queueResponse(200, ['leads' => []]);
        $transport->queueResponse(201, ['id' => 'lead_new', 'email' => 'new@acme.com']);

        $client = new Client(apiKey: 'test_key', transport: $transport);
        $result = $client->leads->upsertByEmail('new@acme.com', [
            'first_name' => 'Jordan',
            'title' => 'Founder',
        ]);

        self::assertSame('lead_new', $result['id']);
        self::assertCount(2, $transport->requests);
        self::assertSame('POST', $transport->requests[1]['method']);
        self::assertSame('https://app.autotouch.ai/api/leads/', $transport->requests[1]['url']);
        self::assertSame([
            'first_name' => 'Jordan',
            'title' => 'Founder',
            'email' => 'new@acme.com',
        ], $transport->lastJsonBody());
    }

    public function testDeleteLeadsSupportsSingleIdAndBatch(): void
    {
        $transport = new FakeTransport();
        $transport->queueResponse(200, ['status' => 'queued']);
        $transport->queueResponse(200, ['status' => 'queued']);

        $client = new Client(apiKey: 'test_key', transport: $transport);

        $client->leads->delete('lead_1');
        self::assertSame('POST', $transport->requests[0]['method']);
        self::assertSame('https://app.autotouch.ai/api/leads/delete', $transport->requests[0]['url']);
        self::assertSame([
            'selection' => [
                'mode' => 'ids',
                'ids' => ['lead_1'],
            ],
        ], $transport->lastJsonBody());

        $client->leads->delete(['lead_1', ' lead_2 ']);
        self::assertSame([
            'selection' => [
                'mode' => 'ids',
                'ids' => ['lead_1', 'lead_2'],
            ],
        ], $transport->lastJsonBody());
    }

    public function testDeleteLeadsRejectsEmptyList(): void
    {
        $client = new Client(apiKey: 'test_key', transport: new FakeTransport());

        $this->expectException(InvalidArgumentException::class);
        $client->leads->delete(['', '   ']);
    }
}
