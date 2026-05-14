# Currency Converter

A Symfony 7 module that fetches exchange rates from [FreeCurrencyAPI](https://freecurrencyapi.com/), stores them in a MySQL database, updates them once a day, and exposes a REST API for currency conversion.

---

## Table of contents

- [Requirements](#requirements)
- [Quick start with Docker](#quick-start-with-docker)
- [Running without Docker](#running-without-docker)
- [Configuration](#configuration)
- [REST API](#rest-api)
- [API documentation (Swagger)](#api-documentation-swagger)
- [Rate limiting](#rate-limiting)
- [Console commands](#console-commands)
- [Using the converter service](#using-the-converter-service)
- [Admin panel](#admin-panel)
- [Scheduler — automatic daily updates](#scheduler--automatic-daily-updates)
- [Running tests](#running-tests)
- [Project structure](#project-structure)
- [Architecture notes](#architecture-notes)

---

## Requirements

| Tool | Version |
|---|---|
| Docker + Docker Compose | v2+ |
| **or** PHP | 8.2+ with `bcmath`, `pdo_mysql`, `intl` |
| **or** PHP | 8.2+ (same) + MySQL 8.0 |
| Composer | 2+ |

---

## Quick start with Docker

### 1. Clone and configure

```bash
git clone <repo-url> currency-converter
cd currency-converter

# Copy the example env and add your API key
cp .env .env.local
```

Open `.env.local` and set your FreeCurrencyAPI key (get a free one at https://freecurrencyapi.com):

```dotenv
FREECURRENCYAPI_KEY=fca_live_xxxxxxxxxxxxxxxxxxxx
```

> **No key?** The project can fall back to [Frankfurter](https://www.frankfurter.app/) — a free, keyless API. See [Configuration](#configuration).

### 2. Start the stack

```bash
docker compose up -d --build
```

This starts four containers:

| Container | Role | Exposed port |
|---|---|---|
| `php` | PHP 8.2-FPM | — |
| `nginx` | Web server | **8080** → 80 |
| `db` | MySQL 8.0 | **3307** → 3306 |
| `messenger_worker` | Async messages + Scheduler | — |

The `php` container's entrypoint handles everything automatically on first boot:
- `composer install`
- wait for MySQL to be ready
- `doctrine:database:create`
- `doctrine:migrations:migrate`
- `cache:warmup`

### 3. Fetch initial exchange rates

```bash
docker compose exec php php bin/console currency:rates:update
```

### 4. Verify

- Swagger UI: http://localhost:8080/api/doc
- API rates: http://localhost:8080/api/currency/rates
- Admin panel: http://localhost:8080/admin/exchange-rates

---

## Running without Docker

### 1. Install dependencies

```bash
composer install
```

### 2. Configure environment

```dotenv
# .env.local
DATABASE_URL="mysql://user:password@127.0.0.1:3306/currency_converter?serverVersion=8.0&charset=utf8mb4"
FREECURRENCYAPI_KEY=fca_live_xxxxxxxxxxxxxxxxxxxx
MESSENGER_TRANSPORT_DSN=doctrine://default?auto_setup=0
```

### 3. Set up the database

```bash
php bin/console doctrine:database:create
php bin/console doctrine:migrations:migrate --no-interaction
```

### 4. Fetch initial rates

```bash
php bin/console currency:rates:update
```

### 5. Start the built-in server

```bash
php -S 127.0.0.1:8080 -t public/
```

---

## Configuration

| Variable | Description | Example |
|---|---|---|
| `DATABASE_URL` | Doctrine DSN | `mysql://app:pw@db:3306/currency_converter?serverVersion=8.0` |
| `FREECURRENCYAPI_KEY` | API key from freecurrencyapi.com | `fca_live_abc123` |
| `MESSENGER_TRANSPORT_DSN` | Messenger transport for async jobs | `doctrine://default?auto_setup=0` |
| `APP_ENV` | Symfony environment (`dev` / `prod`) | `dev` |
| `APP_SECRET` | Symfony secret (change in production) | 32-char random string |

### Switching exchange rate providers

The client is defined via `ExchangeRateClientInterface`. To switch to the keyless Frankfurter API, update `config/services.yaml`:

```yaml
App\CurrencyConverter\Client\ExchangeRateClientInterface:
    '@App\CurrencyConverter\Client\FrankfurterApiClient'
```

---

## REST API

Base URL (Docker): `http://localhost:8080`

All endpoints return JSON and are subject to [rate limiting](#rate-limiting).

### Convert currency

```
GET /api/currency/convert
```

**Query parameters**

| Parameter | Required | Description |
|---|---|---|
| `from` | yes | Source currency ISO 4217 code (e.g. `USD`) |
| `to` | yes | Target currency ISO 4217 code (e.g. `RUB`) |
| `amount` | yes | Amount to convert (numeric string, ≥ 0) |
| `scale` | no | Decimal places in the result (0–10, default `2`) |

**Example**

```bash
curl "http://localhost:8080/api/currency/convert?from=USD&to=RUB&amount=123&scale=4"
```

```json
{
  "from": "USD",
  "to": "RUB",
  "amount": "123",
  "result": "10961.7630"
}
```

**Responses**

| Status | Meaning |
|---|---|
| `200` | Conversion result |
| `404` | Currency code or rate not found in the database |
| `422` | Validation error (missing or invalid parameters) |
| `429` | Rate limit exceeded |

---

### List exchange rates

```
GET /api/currency/rates
```

Returns all stored exchange rates (USD as base) ordered by target currency code.

**Example**

```bash
curl "http://localhost:8080/api/currency/rates"
```

```json
[
  {
    "base": "USD",
    "target": "EUR",
    "rate": "0.92340000",
    "updated_at": "2024-01-15T02:00:00+00:00"
  },
  {
    "base": "USD",
    "target": "RUB",
    "rate": "89.12340000",
    "updated_at": "2024-01-15T02:00:00+00:00"
  }
]
```

**Responses**

| Status | Meaning |
|---|---|
| `200` | Array of rate objects |
| `429` | Rate limit exceeded |

---

## API documentation (Swagger)

Interactive Swagger UI is available at two URLs:

| URL | Description |
|---|---|
| http://localhost:8080/api/doc | Full Swagger UI |
| http://localhost:8080/docs | Short alias |
| http://localhost:8080/api/doc.json | Raw OpenAPI JSON spec |

The UI lets you explore all endpoints, read parameter descriptions, and execute requests directly from the browser.

Only `/api/*` endpoints are included in the spec. The admin HTML page (`/admin/exchange-rates`) is intentionally excluded.

---

## Rate limiting

All API endpoints (`/api/*`) are protected by a sliding-window rate limiter.

| Setting | Value |
|---|---|
| Policy | Sliding window |
| Limit | 30 requests per minute |
| Scope | Per IP address, per endpoint |
| Storage | Symfony cache (`cache.app`) |

When the limit is exceeded the API returns `HTTP 429` with the following headers and body:

**Headers**

| Header | Description |
|---|---|
| `Retry-After` | Seconds until the limit resets |
| `X-RateLimit-Limit` | Maximum requests per window |
| `X-RateLimit-Remaining` | Requests remaining in the current window |
| `X-RateLimit-Reset` | Unix timestamp when the window resets |

**Body**

```json
{
  "error": "Too many requests.",
  "retry_after": 42
}
```

The per-endpoint+IP scope means each endpoint has an independent 30 req/min counter — exhausting the convert endpoint does not affect the rates endpoint.

---

## Console commands

All commands run inside the `php` container when using Docker:

```bash
docker compose exec php php bin/console <command>
```

### Fetch / refresh exchange rates

```bash
php bin/console currency:rates:update
```

Calls the exchange rate provider, upserts all currencies into the `currency` table, then upserts all rates into `exchange_rate` (USD as base). Safe to run at any time — existing rows are updated, not duplicated.

### Convert currency (CLI)

```bash
php bin/console currency:convert 123 USD RUB
php bin/console currency:convert 99.99 EUR GBP --scale=4
```

### Consume the message queue (needed for Symfony Scheduler)

```bash
php bin/console messenger:consume async scheduler_currency_converter --time-limit=3600 -vv
```

The `messenger_worker` container runs this automatically. In production, run it as a supervised long-lived process (systemd, Supervisor, etc.).

### Other useful commands

```bash
# Check scheduler state
php bin/console debug:scheduler

# Check registered routes
php bin/console debug:router

# Clear cache
php bin/console cache:clear
```

---

## Using the converter service

Inject `App\CurrencyConverter\Service\CurrencyConverter` into any service or controller:

```php
use App\CurrencyConverter\Service\CurrencyConverter;
use App\CurrencyConverter\Exception\CurrencyNotFoundException;
use App\CurrencyConverter\Exception\ExchangeRateNotFoundException;

class PricingService
{
    public function __construct(
        private readonly CurrencyConverter $converter,
    ) {}

    public function example(): void
    {
        // Basic usage — returns a BCMath string, 2 decimal places by default
        $result = $this->converter->convert(123, 'USD', 'RUB');
        // e.g. "10961.76"

        // Custom scale (4 decimal places)
        $result = $this->converter->convert('99.99', 'EUR', 'GBP', 4);
        // e.g. "85.4915"

        // Same currency — returns amount unchanged
        $result = $this->converter->convert(50, 'USD', 'USD');
        // "50.00"
    }
}
```

### Signature

```php
public function convert(
    string|int|float $amount,
    string $from,    // ISO 4217 source currency code, e.g. 'USD'
    string $to,      // ISO 4217 target currency code, e.g. 'RUB'
    int $scale = 2,  // decimal places in the result
): string            // BCMath-formatted string, e.g. "10961.76"
```

### Exceptions

| Exception | When |
|---|---|
| `CurrencyNotFoundException` | `$from` or `$to` code is not in the database |
| `ExchangeRateNotFoundException` | Rate for the pair is missing (rates not fetched yet) |

### Precision

All arithmetic uses PHP's `bcmath` extension — no IEEE 754 float errors. Rates are stored as `DECIMAL(20,8)` and Doctrine returns them as `string`. The intermediate cross-rate calculation uses 10 extra digits of precision before rounding to `$scale`.

---

## Admin panel

**URL:** `http://localhost:8080/admin/exchange-rates`

An HTML page that displays all stored exchange rates in a table:

| Column | Description |
|---|---|
| Base | Source currency (always USD) |
| Target | Target currency code and name |
| Rate | How many target units equal 1 USD |
| Updated At | Timestamp of the last API fetch |

The page shows a notice if no rates are stored yet, with instructions to run `currency:rates:update`.

> This page is not included in the Swagger spec. For programmatic access use `GET /api/currency/rates`.

---

## Scheduler — automatic daily updates

Rates are refreshed at **02:00 UTC every day** via Symfony Scheduler.

### How it works

```
Scheduler (UpdateRatesSchedule)
  └─ fires UpdateExchangeRatesMessage at 02:00 UTC
       └─ handled by UpdateExchangeRatesMessageHandler
            └─ calls ExchangeRateUpdater::update()
                 ├─ ExchangeRateClient::fetchCurrencies()  → upserts currency table
                 └─ ExchangeRateClient::fetchLatestRates() → upserts exchange_rate table
```

The `messenger_worker` container keeps the worker process running, so the scheduler fires automatically.

### Alternative: OS cron

If you prefer not to use Symfony Scheduler, disable `messenger_worker` and add a cron entry on the host:

```cron
0 2 * * * docker compose -f /path/to/project/docker-compose.yml exec -T php php bin/console currency:rates:update >> /var/log/currency-update.log 2>&1
```

---

## Running tests

```bash
# Inside Docker
docker compose exec php php vendor/bin/phpunit

# Locally
php vendor/bin/phpunit
```

The test suite is unit-only (no database required). All external dependencies (`HttpClientInterface`, repositories) are mocked.

```
tests/
└── Unit/
    ├── Client/FreeCurrencyApiClientTest.php   — API client, HTTP error handling
    └── Service/CurrencyConverterTest.php      — conversion math, error paths
```

---

## Project structure

```
.
├── docker/
│   ├── nginx/default.conf          Nginx virtual host config
│   └── php/
│       ├── Dockerfile              PHP 8.2-FPM with bcmath, pdo_mysql
│       └── entrypoint.sh           Runs migrations and warmup on first boot
├── docker-compose.yml
├── migrations/                     Doctrine migrations (schema only)
├── config/
│   ├── packages/
│   │   ├── nelmio_api_doc.yaml     Swagger config — scoped to /api/*
│   │   └── rate_limiter.yaml       Sliding window, 30 req/min per IP+endpoint
│   └── routes/
│       └── nelmio_api_doc.yaml     /api/doc and /docs routes
├── src/
│   └── CurrencyConverter/          Self-contained module
│       ├── Client/                 HTTP clients (FreeCurrencyAPI, Frankfurter)
│       ├── Command/                bin/console commands
│       ├── Controller/
│       │   ├── Admin/              HTML admin page (/admin/exchange-rates)
│       │   └── Api/                JSON API endpoints (/api/currency/*)
│       ├── DTO/                    Typed value objects from API responses
│       ├── Entity/                 Currency, ExchangeRate (Doctrine ORM)
│       ├── Exception/              Domain exceptions
│       ├── Message/                Symfony Messenger message
│       ├── MessageHandler/         Wires message → ExchangeRateUpdater
│       ├── RateLimit/              #[RateLimit] attribute + KernelEvents listener
│       ├── Repository/             DB queries (DQL, no raw SQL)
│       ├── Resources/views/        Twig templates (admin panel)
│       ├── Scheduler/              Daily trigger (Symfony Scheduler)
│       └── Service/
│           ├── CurrencyConverter.php    convert() — public API
│           └── ExchangeRateUpdater.php  fetch + upsert logic
└── tests/
```

---

## Architecture notes

**Why USD as the only base currency?**
FreeCurrencyAPI returns all pairs relative to a single base per request. Storing everything relative to USD means one API call per day. Cross-rate conversion uses triangulation: `EUR → RUB = amount × (rate_USD_RUB ÷ rate_USD_EUR)`.

**Why BCMath instead of floats?**
`DECIMAL(20,8)` in MySQL is exact. Doctrine maps it to `string`. All arithmetic (`bcmul`, `bcdiv`, `bcadd`) operates on strings, so no IEEE 754 rounding errors accumulate across operations.

**Why upsert instead of insert-per-day?**
The table stores the *current* rate only. A `UNIQUE` constraint on `(base_currency_id, target_currency_id)` lets `ExchangeRateUpdater` simply call `entity->update(rate, now)` on existing rows. The admin panel always shows the latest snapshot without pagination complexity.

**Why sliding window for rate limiting?**
A fixed window allows bursting — a client can exhaust the full quota at the end of one window and immediately send another full quota at the start of the next, resulting in 60 requests in 2 seconds. A sliding window prevents this by distributing the counter smoothly over time.

**Why per-endpoint buckets?**
Each endpoint has an independent counter keyed by `sha256(ip + '|' + route)`. Exhausting the `/convert` endpoint does not affect `/rates` and vice versa.
