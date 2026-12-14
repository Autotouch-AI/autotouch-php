<?php

declare(strict_types=1);

namespace Autotouch\Resource;

use Autotouch\Client;
use InvalidArgumentException;

/**
 * Endpoints for creating, retrieving, updating, querying, and deleting companies.
 */
final class Companies
{
    private Client $client;

    public function __construct(Client $client)
    {
        $this->client = $client;
    }

    /**
     * Create a new company via POST /companies/.
     *
     * Numeric `employee_count` values are automatically converted to strings
     * as required by the Autotouch API.
     *
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public function create(array $attributes): array
    {
        $body = self::stripNulls($attributes);

        if (array_key_exists('employee_count', $body) && (is_int($body['employee_count']) || is_float($body['employee_count']))) {
            $body['employee_count'] = (string) $body['employee_count'];
        }

        $result = $this->client->request('POST', '/companies/', $body);

        return is_array($result) ? $result : [];
    }

    /**
     * Fetch a single company by ID via GET /companies/{company_id}.
     *
     * @param array<string, mixed> $query Optional query flags (e.g. include_custom_fields, include_provenance, include_relationships).
     *
     * @return array<string, mixed>
     */
    public function get(string $companyId, array $query = []): array
    {
        $normalizedId = self::normalizeId($companyId, 'companyId');
        $result = $this->client->request('GET', '/companies/' . rawurlencode($normalizedId), null, $query);

        return is_array($result) ? $result : [];
    }

    /**
     * Update an existing company via PATCH /companies/{company_id}.
     *
     * Note: `domain` cannot be modified via PATCH /companies/{company_id}.
     *
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public function update(string $companyId, array $attributes): array
    {
        $normalizedId = self::normalizeId($companyId, 'companyId');
        $body = self::stripNulls($attributes);

        if (array_key_exists('domain', $body)) {
            throw new InvalidArgumentException(
                'Field "domain" cannot be updated via PATCH /companies/{id}.'
            );
        }

        $result = $this->client->request('PATCH', '/companies/' . rawurlencode($normalizedId), $body);

        return is_array($result) ? $result : [];
    }

    /**
     * Search, filter, and paginate companies via POST /companies/query.
     *
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    public function query(array $params = []): array
    {
        $body = self::stripNulls($params);

        if (!array_key_exists('qualified_only', $body)) {
            $body['qualified_only'] = false;
        } else {
            $body['qualified_only'] = (bool) $body['qualified_only'];
        }

        if (!array_key_exists('limit', $body)) {
            $body['limit'] = 25;
        }

        if (!is_int($body['limit']) || $body['limit'] < 1) {
            throw new InvalidArgumentException('limit must be an integer greater than or equal to 1.');
        }

        $result = $this->client->request('POST', '/companies/query', $body);

        return is_array($result) ? $result : [];
    }

    /**
     * Delete one or more companies from the workspace via POST /companies/delete.
     *
     * @param string|list<string> $companyIds
     *
     * @return array<string, mixed>
     */
    public function delete(string|array $companyIds): array
    {
        $ids = self::normalizeIds($companyIds, 'companyIds');
        $result = $this->client->request('POST', '/companies/delete', [
            'selection' => [
                'mode' => 'ids',
                'ids' => $ids,
            ],
        ]);

        return is_array($result) ? $result : [];
    }

    private static function normalizeId(string $value, string $label): string
    {
        $cleaned = trim($value);
        if ($cleaned === '') {
            throw new InvalidArgumentException(sprintf('%s must be a non-empty string.', $label));
        }

        return $cleaned;
    }

    /**
     * @param string|array<mixed> $values
     *
     * @return list<string>
     */
    private static function normalizeIds(string|array $values, string $label): array
    {
        $raw = is_string($values) ? [$values] : $values;
        $ids = [];

        foreach ($raw as $item) {
            if (is_string($item) || is_int($item)) {
                $cleaned = trim((string) $item);
                if ($cleaned !== '') {
                    $ids[] = $cleaned;
                }
            }
        }

        if ($ids === []) {
            throw new InvalidArgumentException(sprintf('%s must contain at least one non-empty ID.', $label));
        }

        return $ids;
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    private static function stripNulls(array $payload): array
    {
        return array_filter(
            $payload,
            static fn (mixed $value): bool => $value !== null,
        );
    }
}
