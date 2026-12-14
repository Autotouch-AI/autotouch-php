# Autotouch PHP SDK

Official PHP SDK for [Autotouch AI](https://www.autotouch.ai).

Autotouch is the AI-first sales engagement platform for growing sales teams. AI agents research accounts, find verified emails and mobiles, build sequences and queue parallel-dialer calls. Reps approve every email and message before it goes out, and have the conversations.

- **Zero external runtime dependencies** — built on PHP's standard `ext-curl` and `ext-json` extensions with a pluggable `TransportInterface`.
- **Strict PHP 8.1+ types** — tested across PHP 8.1, 8.2, 8.3, and 8.4.
- **PSR-4 autoloaded** — ready for Composer projects, Laravel, Symfony, and standalone scripts.

## Requirements

- PHP 8.1 or higher
- `ext-curl`
- `ext-json`

## Installation

```bash
composer require autotouch/autotouch-php
```

## Authentication

Generate a scoped Developer API Key in the [Autotouch app](https://app.autotouch.ai) (**Settings → Developer API Keys**; see the [REST API quickstart](https://www.autotouch.ai/docs/api/quickstart) for required scopes such as `leads:read`, `leads:write`, `companies:read`, and `companies:write`).

Set `AUTOTOUCH_API_KEY` in your environment, or pass the API key directly to `Autotouch\Client`:

```bash
export AUTOTOUCH_API_KEY="your-api-key"
```

```php
<?php

declare(strict_types=1);

use Autotouch\Client;

$client = new Client();

$auth = $client->auth->check();
echo $auth['email'] . PHP_EOL;
```

You can also pass `apiKey`, `baseUrl`, `timeout`, `userAgent`, or a custom `TransportInterface` explicitly:

```php
<?php

declare(strict_types=1);

use Autotouch\Client;

$client = new Client(
    apiKey: 'your-api-key',
    baseUrl: 'https://app.autotouch.ai/api',
    timeout: 30.0,
);
```

## Quickstart

### Leads

```php
<?php

declare(strict_types=1);

use Autotouch\Client;

$client = new Client();

// Create a lead
$lead = $client->leads->create([
    'email' => 'alex@acme.com',
    'first_name' => 'Alex',
    'last_name' => 'Rivera',
    'title' => 'VP of Sales',
    'company_name' => 'Acme Corp',
    'company_domain' => 'acme.com',
    'lead_status' => 'qualified',
]);
$leadId = $lead['id'];

// Fetch a lead by ID
$fetched = $client->leads->get($leadId);

// Query leads (emails are returned in email_addresses[].address)
$page = $client->leads->query([
    'search' => 'acme.com',
    'limit' => 25,
]);
foreach ($page['leads'] ?? [] as $item) {
    $primaryEmail = $item['email_addresses'][0]['address'] ?? ($item['email'] ?? '');
    echo $item['id'] . ' ' . $primaryEmail . PHP_EOL;
}

// Update scalar profile fields on a lead
$updated = $client->leads->update($leadId, [
    'title' => 'SVP of Sales',
    'lead_status' => 'qualified',
]);

// Add or merge contact channels (emails and phones)
$client->leads->upsertContactChannels($leadId, [
    'emails' => ['alex.rivera@acme.com'],
    'phones' => ['+1-555-0100'],
]);

// Upsert a lead by email (updates scalar fields if an exact match exists, creates otherwise)
$upserted = $client->leads->upsertByEmail('alex@acme.com', [
    'title' => 'CRO',
    'company_name' => 'Acme Corp',
]);

// Delete one or more leads
$client->leads->delete($leadId);
// Or delete in batch:
// $client->leads->delete([$leadId1, $leadId2]);
```

### Companies

```php
<?php

declare(strict_types=1);

use Autotouch\Client;

$client = new Client();

// Create a company (numeric employee_count is automatically serialized as a string)
$company = $client->companies->create([
    'name' => 'Acme Corp',
    'domain' => 'acme.com',
    'industry' => 'Software',
    'employee_count' => 120,
    'city' => 'New York',
    'country' => 'United States',
]);
$companyId = $company['id'];

// Fetch a company by ID
$fetched = $client->companies->get($companyId);

// Query companies
$page = $client->companies->query([
    'search' => 'acme.com',
    'qualified_only' => false,
    'limit' => 25,
]);
foreach ($page['companies'] ?? [] as $item) {
    echo $item['id'] . ' ' . ($item['name'] ?? '') . PHP_EOL;
}

// Update a company (domain is immutable via PATCH /companies/{id})
$updated = $client->companies->update($companyId, [
    'industry' => 'B2B SaaS',
    'employee_count' => '150',
]);

// Delete one or more companies from the workspace
$client->companies->delete($companyId);
```

### Error Handling

```php
<?php

declare(strict_types=1);

use Autotouch\Client;
use Autotouch\Exception\ApiException;
use Autotouch\Exception\AuthenticationException;
use Autotouch\Exception\AutotouchException;
use Autotouch\Exception\NetworkException;
use Autotouch\Exception\NotFoundException;
use Autotouch\Exception\RateLimitException;
use Autotouch\Exception\ValidationException;

$client = new Client();

try {
    $client->auth->check();
} catch (AuthenticationException $e) {
    // HTTP 401 — invalid, expired, or revoked API key
    echo sprintf("Authentication failed (%d): %s\n", $e->getStatusCode(), $e->getMessage());
} catch (ValidationException $e) {
    // HTTP 400 or 422 — invalid request payload
    echo sprintf("Validation error (%d): %s\n", $e->getStatusCode(), $e->getMessage());
} catch (NotFoundException $e) {
    // HTTP 404 — record not found
    echo sprintf("Not found (%d): %s\n", $e->getStatusCode(), $e->getMessage());
} catch (RateLimitException $e) {
    // HTTP 429 — rate limit exceeded
    echo sprintf("Rate limited (retry after %ss): %s\n", $e->getRetryAfter() ?? '?', $e->getMessage());
} catch (ApiException $e) {
    // Any other HTTP 4xx/5xx API error
    echo sprintf("API error (%d): %s\n", $e->getStatusCode(), $e->getMessage());
} catch (NetworkException $e) {
    // Transport or connectivity failure
    echo sprintf("Network error: %s\n", $e->getMessage());
} catch (AutotouchException $e) {
    // Configuration or client error
    echo sprintf("Client error: %s\n", $e->getMessage());
}
```

### Custom HTTP Transport

Pass any implementation of `Autotouch\Http\TransportInterface` to `Client` to wrap requests with your own HTTP stack, middleware, or test doubles:

```php
$client = new Client(
    apiKey: 'your-api-key',
    transport: $customTransport,
);
```

## API Reference

| Method | HTTP Endpoint | Description |
| --- | --- | --- |
| `$client->auth->check()` | `GET /auth/check` | Verify credentials and inspect granted scopes |
| `$client->leads->create(array $attributes)` | `POST /leads/` | Create a lead |
| `$client->leads->get(string $leadId)` | `GET /leads/{lead_id}` | Retrieve a lead by ID |
| `$client->leads->update(string $leadId, array $attributes)` | `PUT /leads/{lead_id}` | Update a lead's scalar profile fields |
| `$client->leads->upsertContactChannels(string $leadId, array $channels)` | `POST /leads/{lead_id}/contact-channels` | Add or merge email and phone channels on a lead |
| `$client->leads->query(array $params = [])` | `POST /leads/query` | Search, filter, and paginate leads |
| `$client->leads->upsertByEmail(string $email, array $attributes = [])` | `POST /leads/query` + `PUT`/`POST` | Update matching lead by email or create a new lead |
| `$client->leads->delete(string\|array $leadIds)` | `POST /leads/delete` | Delete one or more leads by ID |
| `$client->companies->create(array $attributes)` | `POST /companies/` | Create a company |
| `$client->companies->get(string $companyId, array $query = [])` | `GET /companies/{company_id}` | Retrieve a company by ID |
| `$client->companies->update(string $companyId, array $attributes)` | `PATCH /companies/{company_id}` | Update a company's fields (excluding `domain`) |
| `$client->companies->query(array $params = [])` | `POST /companies/query` | Search, filter, and paginate companies |
| `$client->companies->delete(string\|array $companyIds)` | `POST /companies/delete` | Remove one or more companies from the workspace |

## Development

```bash
composer validate --strict
composer install
vendor/bin/phpunit
```

## Related Resources

- [Autotouch AI](https://www.autotouch.ai)
- [Autotouch App](https://app.autotouch.ai)
- [REST API Quickstart](https://www.autotouch.ai/docs/api/quickstart)
- [Integrations](https://www.autotouch.ai/integrations)
- [Autotouch CLI (`pipx install autotouch-cli`)](https://www.autotouch.ai/docs/api/cli)
- [Connect ChatGPT, Claude & MCP Clients](https://www.autotouch.ai/docs/api/connect-chatgpt-claude)

## License

MIT — see [LICENSE](LICENSE).
