# RateLens

RateLens is a compact Laravel REST API for browsing reference exchange rates, converting amounts, and analyzing rate changes over time. Rates come from [Frankfurter](https://frankfurter.dev/); they are reference rates, not live trading quotes.

## Stack

- Laravel 13 / PHP 8.4
- PostgreSQL 17 for persisted currency and rate data
- Redis 7.4 for response caching
- Frankfurter API v2
- OpenAPI 3.1 contract with Swagger UI at `/docs`
- Docker Compose for local development

## Run locally

Requirements: Docker Desktop with the Linux engine running and Docker Compose v2.

1. Copy `.env.example` to `.env`.
2. Start the services: `docker compose up --build -d`.
3. Generate the app key: `docker compose exec app php artisan key:generate`.
4. Apply database migrations: `docker compose exec app php artisan migrate --force`.
5. Open the interactive API docs at <http://localhost:8080/docs>.

The API health endpoint is <http://localhost:8080/api/v1/health>. The OpenAPI file is available at <http://localhost:8080/openapi.yaml>.

## API examples

```http
GET /api/v1/currencies?search=united
GET /api/v1/rates/latest?base=EUR&symbols=USD,GBP
GET /api/v1/rates/historical?date=2025-11-28&base=EUR&symbols=USD
GET /api/v1/rates/timeseries?start_date=2025-11-01&end_date=2025-11-30&base=EUR&symbols=USD
GET /api/v1/convert?from=EUR&to=USD&amount=125.50&precision=2
GET /api/v1/analysis/change?base=EUR&quote=USD&start_date=2025-11-01&end_date=2025-11-30
```

All successful responses contain `data`; rate responses include `meta.source` and `meta.stale`. Errors use one `error` object with a stable code and message. Each response includes an `X-Request-ID` header for log correlation. Amounts and rates are JSON decimal strings. Currency input is normalized to uppercase.

## Caching and resilience

- Latest rates: 15 minutes by default.
- Historical daily rates: 24 hours.
- Time series: 6 hours.
- Currency catalog: 24 hours.

TTL values and upstream timeout/retries are configurable through `.env`. When Frankfurter is unavailable, RateLens can serve previously stored values and marks the response `meta.stale: true`; if no suitable stored data exists, it returns `503`.

## Tests and quality checks

Run the test suite in an isolated container. It uses an in-memory SQLite database and array cache, so it cannot change the development database or Redis cache:

```sh
docker compose run --rm test
```

The suite uses mocked Frankfurter responses. CI runs the suite against PostgreSQL and lints `public/openapi.yaml`.

## Technical design

See [docs/TECHNICAL_SPECIFICATION.md](docs/TECHNICAL_SPECIFICATION.md) for business requirements, database schema, endpoint contracts, acceptance criteria, and the delivery plan.

## Data limitations

Frankfurter publishes reference rates from central banks and other official sources. Publication timing can differ by provider; weekends and holidays may not have their own observations. RateLens returns the date supplied by Frankfurter and does not synthesize missing daily rates. This service is not intended for real-time trading or financial advice.
