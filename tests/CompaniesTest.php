<?php

declare(strict_types=1);

namespace Autotouch\Tests;

use Autotouch\Client;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class CompaniesTest extends TestCase
{
    public function testCreateCompanyConvertsEmployeeCountToString(): void
    {
        $transport = new FakeTransport();
        $transport->queueResponse(201, ['id' => 'comp_123', 'created' => true]);

        $client = new Client(apiKey: 'test_key', transport: $transport);
        $company = $client->companies->create([
            'name' => 'Acme Corp',
            'domain' => 'acme.com',
            'industry' => 'Software',
            'employee_count' => 120,
            'notes' => null,
        ]);

        self::assertSame('comp_123', $company['id']);
        self::assertSame('POST', $transport->requests[0]['method']);
        self::assertSame('https://app.autotouch.ai/api/companies/', $transport->requests[0]['url']);
        self::assertSame([
            'name' => 'Acme Corp',
            'domain' => 'acme.com',
            'industry' => 'Software',
            'employee_count' => '120',
        ], $transport->lastJsonBody());
    }

    public function testGetCompanyUrlEncodesIdAndForwardsQueryFlags(): void
    {
        $transport = new FakeTransport();
        $transport->queueResponse(200, ['id' => 'comp_123', 'name' => 'Acme Corp']);

        $client = new Client(apiKey: 'test_key', transport: $transport);
        $company = $client->companies->get('comp_123', [
            'include_custom_fields' => true,
            'include_provenance' => false,
        ]);

        self::assertSame('Acme Corp', $company['name']);
        self::assertSame('GET', $transport->requests[0]['method']);
        self::assertSame(
            'https://app.autotouch.ai/api/companies/comp_123?include_custom_fields=true&include_provenance=false',
            $transport->requests[0]['url'],
        );
    }

    public function testUpdateCompanyUsesPatch(): void
    {
        $transport = new FakeTransport();
        $transport->queueResponse(200, ['id' => 'comp_123', 'industry' => 'B2B SaaS']);

        $client = new Client(apiKey: 'test_key', transport: $transport);
        $updated = $client->companies->update('comp_123', [
            'industry' => 'B2B SaaS',
            'employee_count' => '150',
            'city' => null,
        ]);

        self::assertSame('B2B SaaS', $updated['industry']);
        self::assertSame('PATCH', $transport->requests[0]['method']);
        self::assertSame('https://app.autotouch.ai/api/companies/comp_123', $transport->requests[0]['url']);
        self::assertSame([
            'industry' => 'B2B SaaS',
            'employee_count' => '150',
        ], $transport->lastJsonBody());
    }

    public function testUpdateCompanyRejectsDomainField(): void
    {
        $client = new Client(apiKey: 'test_key', transport: new FakeTransport());

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('domain');

        $client->companies->update('comp_123', ['domain' => 'new-acme.com']);
    }

    public function testQueryCompaniesAppliesDefaultsAndCustomParameters(): void
    {
        $transport = new FakeTransport();
        $transport->queueResponse(200, ['companies' => [], 'total' => 0, 'has_more' => false]);
        $transport->queueResponse(200, ['companies' => [['id' => 'comp_1']], 'total' => 1, 'has_more' => false]);

        $client = new Client(apiKey: 'test_key', transport: $transport);

        $client->companies->query();
        self::assertSame('POST', $transport->requests[0]['method']);
        self::assertSame('https://app.autotouch.ai/api/companies/query', $transport->requests[0]['url']);
        self::assertSame([
            'qualified_only' => false,
            'limit' => 25,
        ], $transport->lastJsonBody());

        $page = $client->companies->query([
            'search' => 'acme.com',
            'qualified_only' => true,
            'limit' => 50,
            'cursor' => 'next_abc',
        ]);

        self::assertCount(1, $page['companies']);
        self::assertSame([
            'search' => 'acme.com',
            'qualified_only' => true,
            'limit' => 50,
            'cursor' => 'next_abc',
        ], $transport->lastJsonBody());
    }

    public function testQueryCompaniesRejectsInvalidLimit(): void
    {
        $client = new Client(apiKey: 'test_key', transport: new FakeTransport());

        $this->expectException(InvalidArgumentException::class);
        $client->companies->query(['limit' => 0]);
    }

    public function testDeleteCompaniesSupportsSingleIdAndBatch(): void
    {
        $transport = new FakeTransport();
        $transport->queueResponse(200, ['success' => true, 'status' => 'queued']);
        $transport->queueResponse(200, ['success' => true, 'status' => 'queued']);

        $client = new Client(apiKey: 'test_key', transport: $transport);

        $client->companies->delete('comp_1');
        self::assertSame('POST', $transport->requests[0]['method']);
        self::assertSame('https://app.autotouch.ai/api/companies/delete', $transport->requests[0]['url']);
        self::assertSame([
            'selection' => [
                'mode' => 'ids',
                'ids' => ['comp_1'],
            ],
        ], $transport->lastJsonBody());

        $client->companies->delete(['comp_1', 'comp_2']);
        self::assertSame([
            'selection' => [
                'mode' => 'ids',
                'ids' => ['comp_1', 'comp_2'],
            ],
        ], $transport->lastJsonBody());
    }

    public function testDeleteCompaniesRejectsEmptyList(): void
    {
        $client = new Client(apiKey: 'test_key', transport: new FakeTransport());

        $this->expectException(InvalidArgumentException::class);
        $client->companies->delete([]);
    }
}
