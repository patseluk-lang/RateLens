<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\ExchangeRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RateLensApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_reports_database_and_redis_status(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('data.database', 'ok')
            ->assertJsonPath('data.redis', 'ok')
            ->assertHeader('X-Request-ID');
    }

    public function test_latest_rates_are_returned_and_persisted(): void
    {
        Cache::flush();
        Http::fake([
            'https://api.frankfurter.dev/v2/rates*' => Http::response([
                ['date' => '2025-11-28', 'base' => 'EUR', 'quote' => 'USD', 'rate' => 1.1645],
            ]),
        ]);

        $this->getJson('/api/v1/rates/latest?base=eur&symbols=usd')
            ->assertOk()
            ->assertJsonPath('data.base', 'EUR')
            ->assertJsonPath('data.rates.USD', '1.164500000000')
            ->assertJsonPath('meta.stale', false);

        $this->assertDatabaseHas('exchange_rates', [
            'base_currency' => 'EUR',
            'quote_currency' => 'USD',
            'rate_date' => '2025-11-28',
        ]);
    }

    public function test_stored_rates_are_served_as_stale_when_frankfurter_is_unavailable(): void
    {
        Currency::query()->create(['code' => 'EUR', 'name' => 'Euro']);
        Currency::query()->create(['code' => 'USD', 'name' => 'United States Dollar']);
        ExchangeRate::query()->create([
            'base_currency' => 'EUR',
            'quote_currency' => 'USD',
            'rate_date' => '2025-11-28',
            'rate' => '1.164500000000',
            'provider' => 'frankfurter',
        ]);
        Cache::flush();
        Http::fake(['https://api.frankfurter.dev/v2/rates*' => Http::response([], 503)]);

        $this->getJson('/api/v1/rates/latest?base=EUR&symbols=USD')
            ->assertOk()
            ->assertJsonPath('data.rates.USD', '1.164500000000')
            ->assertJsonPath('data.rate_dates.USD', '2025-11-28')
            ->assertJsonPath('meta.stale', true);
    }

    public function test_upstream_failure_without_stored_data_returns_service_unavailable(): void
    {
        Http::fake(['https://api.frankfurter.dev/v2/rates*' => Http::response([], 503)]);

        $this->getJson('/api/v1/rates/latest?base=EUR&symbols=USD')
            ->assertStatus(503)
            ->assertJsonPath('error.code', 'UPSTREAM_UNAVAILABLE');
    }

    public function test_conversion_uses_decimal_rounding(): void
    {
        Http::fake([
            'https://api.frankfurter.dev/v2/rates*' => Http::response([
                ['date' => '2025-11-28', 'base' => 'EUR', 'quote' => 'USD', 'rate' => 1.1645],
            ]),
        ]);

        $this->getJson('/api/v1/convert?from=EUR&to=USD&amount=125.50&precision=2')
            ->assertOk()
            ->assertJsonPath('data.amount', '125.50')
            ->assertJsonPath('data.converted_amount', '146.14')
            ->assertJsonPath('data.date', '2025-11-28');
    }

    public function test_same_currency_conversion_does_not_call_provider(): void
    {
        Http::fake(['https://api.frankfurter.dev/v2/rates*' => Http::response([])]);

        $this->getJson('/api/v1/convert?from=EUR&to=EUR&amount=10.5')
            ->assertOk()
            ->assertJsonPath('data.rate', '1.000000000000')
            ->assertJsonPath('data.converted_amount', '10.50');

        Http::assertNothingSent();
    }

    public function test_invalid_currency_is_returned_in_the_documented_error_shape(): void
    {
        $this->getJson('/api/v1/rates/latest?base=EURO')
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonStructure(['error' => ['code', 'message', 'details']]);
    }

    public function test_analysis_calculates_period_statistics(): void
    {
        Http::fake([
            'https://api.frankfurter.dev/v2/rates*' => Http::response([
                ['date' => '2025-11-03', 'base' => 'EUR', 'quote' => 'USD', 'rate' => 1.1],
                ['date' => '2025-11-04', 'base' => 'EUR', 'quote' => 'USD', 'rate' => 1.2],
            ]),
        ]);

        $this->getJson('/api/v1/analysis/change?base=EUR&quote=USD&start_date=2025-11-01&end_date=2025-11-05')
            ->assertOk()
            ->assertJsonPath('data.absolute_change', '0.100000000000')
            ->assertJsonPath('data.percent_change', '9.09090909')
            ->assertJsonPath('data.average_rate', '1.150000000000')
            ->assertJsonPath('data.observations', 2);
    }

    public function test_small_rates_sent_as_json_numbers_in_exponent_form_are_accepted(): void
    {
        Http::fake([
            'https://api.frankfurter.dev/v2/rates*' => Http::response(
                '[{"date":"2025-11-28","base":"IDR","quote":"EUR","rate":5.33e-5}]',
                200,
                ['Content-Type' => 'application/json'],
            ),
        ]);

        $this->getJson('/api/v1/rates/latest?base=IDR&symbols=EUR')
            ->assertOk()
            ->assertJsonPath('data.rates.EUR', '0.000053300000')
            ->assertJsonPath('meta.stale', false);
    }

    public function test_provider_client_error_is_not_retried_and_maps_to_not_found(): void
    {
        Http::fake([
            'https://api.frankfurter.dev/v2/rates*' => Http::response(['status' => 422, 'message' => 'invalid currency: ABC'], 422),
        ]);

        $this->getJson('/api/v1/rates/latest?base=ABC')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'CURRENCY_OR_RATE_NOT_FOUND');

        Http::assertSentCount(1);
    }

    public function test_unknown_endpoint_is_not_reported_as_missing_currency(): void
    {
        $this->getJson('/api/v1/does-not-exist')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_missing_conversion_pair_uses_the_documented_error_code(): void
    {
        Http::fake([
            'https://api.frankfurter.dev/v2/rates*' => Http::response([
                ['date' => '2025-11-28', 'base' => 'EUR', 'quote' => 'GBP', 'rate' => 0.87],
            ]),
        ]);

        $this->getJson('/api/v1/convert?from=EUR&to=USD&amount=10')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'CURRENCY_OR_RATE_NOT_FOUND');
    }
}
