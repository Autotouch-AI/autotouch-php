<?php

declare(strict_types=1);

namespace Autotouch\Resource;

use Autotouch\Client;
use InvalidArgumentException;

/**
 * Endpoints for creating, retrieving, updating, querying, upserting, and deleting leads.
 */
final class Leads
{
    /** @var list<string> */
    private const CONTACT_CHANNEL_FIELDS = [
        'email',
        'emails',
        'email_addresses',
        'emailAddresses',
        'phone',
        'phones',
        'phone_number',
        'primary_phone',
        'phone_numbers',
        'phoneNumbers',
    ];

    private Client $client;

    public function __construct(Client $client)
    {
        $this->client = $client;
    }

    /**
     * Create a new lead via POST /leads/.
     *
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public function create(array $attributes): array
    {
        $body = self::stripNulls($attributes);
        $result = $this->client->request('POST', '/leads/', $body);

        return is_array($result) ? $result : [];
    }

    /**
     * Fetch a single lead by ID via GET /leads/{lead_id}.
     *
     * @return array<string, mixed>
     */
    public function get(string $leadId): array
    {
        $normalizedId = self::normalizeId($leadId, 'leadId');
        $result = $this->client->request('GET', '/leads/' . rawurlencode($normalizedId));

        return is_array($result) ? $result : [];
    }

    /**
     * Update scalar profile fields on an existing lead via PUT /leads/{lead_id}.
     *
     * Contact channels (emails and phones) are managed separately through
     * upsertContactChannels() (POST /leads/{lead_id}/contact-channels).
     *
     * @param array<string, mixed> $attributes Scalar profile fields only.
     *
     * @return array<string, mixed>
     */
    public function update(string $leadId, array $attributes): array
    {
        $normalizedId = self::normalizeId($leadId, 'leadId');
        $body = self::stripNulls($attributes);

        foreach (self::CONTACT_CHANNEL_FIELDS as $field) {
            if (array_key_exists($field, $body)) {
                throw new InvalidArgumentException(sprintf(
                    'Field "%s" cannot be updated via PUT /leads/{id}. Use upsertContactChannels() to add or update contact channels.',
                    $field,
                ));
            }
        }

        $result = $this->client->request('PUT', '/leads/' . rawurlencode($normalizedId), $body);

        return is_array($result) ? $result : [];
    }

    /**
     * Add or merge email/phone contact channels onto an existing lead via
     * POST /leads/{lead_id}/contact-channels.
     *
     * Accepted keys: emails (or email_addresses), phones (or phone_numbers).
     *
     * @param array<string, mixed> $channels
     *
     * @return array<string, mixed>
     */
    public function upsertContactChannels(string $leadId, array $channels): array
    {
        $normalizedId = self::normalizeId($leadId, 'leadId');
        $body = self::stripNulls($channels);

        $hasEmails = array_key_exists('emails', $body) || array_key_exists('email_addresses', $body) || array_key_exists('emailAddresses', $body);
        $hasPhones = array_key_exists('phones', $body) || array_key_exists('phone_numbers', $body) || array_key_exists('phoneNumbers', $body);

        if (!$hasEmails && !$hasPhones) {
            throw new InvalidArgumentException(
                'Provide at least one of emails, email_addresses, phones, or phone_numbers.'
            );
        }

        if (array_key_exists('emails', $body) && (array_key_exists('email_addresses', $body) || array_key_exists('emailAddresses', $body))) {
            throw new InvalidArgumentException('Provide emails or email_addresses, not both.');
        }

        if (array_key_exists('phones', $body) && (array_key_exists('phone_numbers', $body) || array_key_exists('phoneNumbers', $body))) {
            throw new InvalidArgumentException('Provide phones or phone_numbers, not both.');
        }

        $result = $this->client->request(
            'POST',
            '/leads/' . rawurlencode($normalizedId) . '/contact-channels',
            $body,
        );

        return is_array($result) ? $result : [];
    }

    /**
     * Search, filter, and paginate leads via POST /leads/query.
     *
     * Supports top-level convenience keys `limit` (default 25) and `cursor`,
     * or an explicit `pagination` array, alongside `search`, `filter`, `sort`,
     * `include_count`, `include_research_data`, and `visible_columns`.
     *
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    public function query(array $params = []): array
    {
        $body = self::stripNulls($params);

        $pagination = [];
        if (isset($body['pagination']) && is_array($body['pagination'])) {
            $pagination = self::stripNulls($body['pagination']);
            unset($body['pagination']);
        }

        if (array_key_exists('limit', $body)) {
            $pagination['limit'] = $body['limit'];
            unset($body['limit']);
        }

        if (array_key_exists('cursor', $body)) {
            $pagination['cursor'] = $body['cursor'];
            unset($body['cursor']);
        }

        if (!array_key_exists('limit', $pagination)) {
            $pagination['limit'] = 25;
        }

        if (!is_int($pagination['limit']) || $pagination['limit'] < 1) {
            throw new InvalidArgumentException('limit must be an integer greater than or equal to 1.');
        }

        $body['pagination'] = $pagination;

        $result = $this->client->request('POST', '/leads/query', $body);

        return is_array($result) ? $result : [];
    }

    /**
     * Find a lead by exact email match (case-insensitive across `email` and
     * `email_addresses[].address`) and update its scalar profile fields, or
     * create a new lead when no match exists.
     *
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public function upsertByEmail(string $email, array $attributes = []): array
    {
        $normalizedEmail = self::normalizeId($email, 'email');
        $targetLower = strtolower($normalizedEmail);

        $page = $this->query([
            'search' => $normalizedEmail,
            'limit' => 25,
        ]);

        $leads = isset($page['leads']) && is_array($page['leads']) ? $page['leads'] : [];
        $existingLead = null;
        $existingId = null;

        foreach ($leads as $lead) {
            if (!is_array($lead)) {
                continue;
            }
            if (self::leadMatchesEmail($lead, $targetLower)) {
                $rawId = $lead['id'] ?? $lead['_id'] ?? null;
                if (is_string($rawId) && trim($rawId) !== '') {
                    $existingLead = $lead;
                    $existingId = trim($rawId);
                    break;
                }
            }
        }

        if ($existingId !== null) {
            $scalarUpdates = self::stripNulls($attributes);
            foreach (self::CONTACT_CHANNEL_FIELDS as $field) {
                unset($scalarUpdates[$field]);
            }
            unset($scalarUpdates['custom_fields']);

            if ($scalarUpdates !== []) {
                return $this->update($existingId, $scalarUpdates);
            }

            return $existingLead ?? $this->get($existingId);
        }

        $createPayload = self::stripNulls($attributes);
        $createPayload['email'] = $normalizedEmail;

        return $this->create($createPayload);
    }

    /**
     * Delete one or more leads by ID via POST /leads/delete.
     *
     * @param string|list<string> $leadIds
     *
     * @return array<string, mixed>
     */
    public function delete(string|array $leadIds): array
    {
        $ids = self::normalizeIds($leadIds, 'leadIds');
        $result = $this->client->request('POST', '/leads/delete', [
            'selection' => [
                'mode' => 'ids',
                'ids' => $ids,
            ],
        ]);

        return is_array($result) ? $result : [];
    }

    /**
     * @param array<string, mixed> $lead
     */
    private static function leadMatchesEmail(array $lead, string $targetLower): bool
    {
        if (isset($lead['email']) && is_string($lead['email']) && strtolower(trim($lead['email'])) === $targetLower) {
            return true;
        }

        if (isset($lead['email_addresses']) && is_array($lead['email_addresses'])) {
            foreach ($lead['email_addresses'] as $entry) {
                if (is_string($entry) && strtolower(trim($entry)) === $targetLower) {
                    return true;
                }
                if (is_array($entry)) {
                    foreach (['address', 'email', 'value'] as $key) {
                        if (isset($entry[$key]) && is_string($entry[$key]) && strtolower(trim($entry[$key])) === $targetLower) {
                            return true;
                        }
                    }
                }
            }
        }

        return false;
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
