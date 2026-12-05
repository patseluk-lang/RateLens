<?php

namespace App\Services;

use App\Exceptions\UpstreamUnavailableException;
use App\Exceptions\RateNotFoundException;
use App\Models\ExchangeRate;
use App\Support\Decimal;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use RedisException;
use Throwable;

class RateService
{
    public function __construct(
        private readonly FrankfurterClient $client,
        private readonly CurrencyCatalogService $currencies,
    ) {
    }

    public function latest(string $base, array $quotes = []): array
    {
        sort($quotes);

        return $this->getRates(
            ['base' => $base, ...($quotes === [] ? [] : ['quotes' => implode(',', $quotes)])],
            'latest',
            config('services.frankfurter.latest_ttl', 900),
            $base,
            $quotes,
        );
    }

    public function historical(string $date, string $base, array $quotes = []): array
    {
        sort($quotes);

        return $this->getRates(
            ['date' => $date, 'base' => $base, ...($quotes === [] ? [] : ['quotes' => implode(',', $quotes)])],
            'historical',
            config('services.frankfurter.historical_ttl', 86400),
            $base,
            $quotes,
            $date,
        );
    }

    public function timeseries(string $start, string $end, string $base, string $quote): array
    {
        return $this->getRates(
            ['from' => $start, 'to' => $end, 'base' => $base, 'quotes' => $quote],
            'timeseries',
            config('services.frankfurter.timeseries_ttl', 21600),
            $base,
            [$quote],
            null,
            true,
        );
    }

    private function getRates(
        array $query,
        string $kind,
        int $ttl,
        string $base,
        array $quotes,
        ?string $requestedDate = null,
        bool $multipleDates = false,
    ): array {
        sort($quotes);
        $key = 'ratelens.'.$kind.'.'.hash('sha256', json_encode([$query, $quotes]));

        if (is_array($cached = $this->cached($key))) {
            return ['data' => $cached, 'stale' => false];
        }

        // Identical requests arriving together wait for the first one to fill the cache
        // instead of all calling Frankfurter at once.
        return $this->onePerKey($key, function () use ($key, $query, $ttl, $base, $quotes, $requestedDate, $multipleDates) {
            if (is_array($cached = $this->cached($key))) {
                return ['data' => $cached, 'stale' => false];
            }

            return $this->fetch($key, $query, $ttl, $base, $quotes, $requestedDate, $multipleDates);
        });
    }

    private function fetch(
        string $key,
        array $query,
        int $ttl,
        string $base,
        array $quotes,
        ?string $requestedDate,
        bool $multipleDates,
    ): array {
        try {
            $rows = $this->normalizeRows($this->client->rates($query), $base);

            if ($quotes !== []) {
                $rows = array_values(array_filter($rows, fn (array $row) => in_array($row['quote'], $quotes, true)));
            }

            if ($rows === []) {
                throw new RateNotFoundException('No rate data was returned.');
            }

            $this->persist($rows, $base);
            $data = $this->shape($rows, $base, $multipleDates);
            try {
                Cache::put($key, $data, now()->addSeconds($ttl));
            } catch (Throwable) {
                // A cache outage must not turn a successful provider response into an API failure.
            }

            return ['data' => $data, 'stale' => false];
        } catch (RateNotFoundException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $rows = $this->fromDatabase($base, $quotes, $requestedDate, $query, $multipleDates);

            if ($rows === []) {
                throw new UpstreamUnavailableException(previous: $exception);
            }

            return ['data' => $this->shape($rows, $base, $multipleDates), 'stale' => true];
        }
    }

    private function cached(string $key): mixed
    {
        try {
            return Cache::get($key);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Runs the callback while holding a cache lock for the key. If the lock cannot be
     * taken in time, or the cache store is down, the callback runs without the lock.
     */
    private function onePerKey(string $key, Closure $callback): array
    {
        try {
            return Cache::lock($key.'.lock', 20)->block(10, $callback);
        } catch (LockTimeoutException|RedisException) {
            return $callback();
        }
    }

    private function normalizeRows(array $payload, string $base): array
    {
        $rows = [];

        foreach ($payload as $item) {
            if (! is_array($item) || ! isset($item['rate'])) {
                continue;
            }

            $quote = strtoupper((string) ($item['quote'] ?? ''));
            $rowBase = strtoupper((string) ($item['base'] ?? $base));
            $date = (string) ($item['date'] ?? now()->toDateString());
            $rate = $this->decimal($item['rate']);

            if (preg_match('/^[A-Z0-9]{3}$/', $quote) === 1 && $rowBase === $base && bccomp($rate, '0', 12) > 0) {
                $rows[] = ['base' => $rowBase, 'quote' => $quote, 'date' => $date, 'rate' => $rate];
            }
        }

        usort($rows, fn (array $a, array $b) => [$a['date'], $a['quote']] <=> [$b['date'], $b['quote']]);

        return $rows;
    }

    /**
     * Frankfurter sends rates as JSON numbers, so small rates (for example IDR to EUR)
     * arrive as floats that PHP prints in exponent form, like 5.3E-5.
     */
    private function decimal(mixed $value): string
    {
        if (is_int($value) || is_float($value)) {
            $value = json_encode($value);
        }

        if (! is_string($value) || preg_match('/^(\d+(?:\.\d+)?)(?:[eE]([+-]?\d+))?$/', $value, $matches) !== 1) {
            throw new UpstreamUnavailableException('Frankfurter returned an invalid rate.');
        }

        $mantissa = $matches[1];
        $exponent = (int) ($matches[2] ?? 0);

        if ($exponent === 0) {
            return Decimal::roundHalfUp($mantissa, 12);
        }

        return Decimal::roundHalfUp(bcmul($mantissa, bcpow('10', (string) $exponent, 30), 30), 12);
    }

    private function persist(array $rows, string $base): void
    {
        $quoteCodes = array_column($rows, 'quote');
        $this->currencies->ensureCodes([$base, ...$quoteCodes]);
        $now = now();
        $records = array_map(fn (array $row) => [
            'base_currency' => $row['base'],
            'quote_currency' => $row['quote'],
            'rate_date' => $row['date'],
            'rate' => $row['rate'],
            'provider' => 'frankfurter',
            'created_at' => $now,
            'updated_at' => $now,
        ], $rows);

        ExchangeRate::query()->upsert(
            $records,
            ['base_currency', 'quote_currency', 'rate_date', 'provider'],
            ['rate', 'updated_at'],
        );
    }

    private function fromDatabase(string $base, array $quotes, ?string $requestedDate, array $query, bool $multipleDates): array
    {
        $rates = ExchangeRate::query()->where('base_currency', $base)->where('provider', 'frankfurter');

        if ($quotes !== []) {
            $rates->whereIn('quote_currency', $quotes);
        }

        if ($multipleDates) {
            $rates->whereBetween('rate_date', [$query['from'], $query['to']]);

            return $rates->orderBy('rate_date')->get()
                ->map(fn (ExchangeRate $rate) => ['base' => $base, 'quote' => $rate->quote_currency, 'date' => $rate->rate_date->format('Y-m-d'), 'rate' => (string) $rate->rate])
                ->all();
        }

        if ($requestedDate !== null) {
            $rates->whereDate('rate_date', '<=', $requestedDate);
        }

        $found = $rates->orderByDesc('rate_date')->get()->unique('quote_currency');

        return $found->map(fn (ExchangeRate $rate) => ['base' => $base, 'quote' => $rate->quote_currency, 'date' => $rate->rate_date->format('Y-m-d'), 'rate' => (string) $rate->rate])->values()->all();
    }

    private function shape(array $rows, string $base, bool $multipleDates): array
    {
        if ($multipleDates) {
            return array_map(fn (array $row) => [
                'base' => $row['base'], 'quote' => $row['quote'], 'date' => $row['date'], 'rate' => $row['rate'],
            ], $rows);
        }

        $byQuote = [];
        foreach ($rows as $row) {
            if (! isset($byQuote[$row['quote']]) || $row['date'] > $byQuote[$row['quote']]['date']) {
                $byQuote[$row['quote']] = ['date' => $row['date'], 'rate' => $row['rate']];
            }
        }

        $dates = array_column($byQuote, 'date');
        ksort($byQuote);

        return [
            'base' => $base,
            'date' => $dates === [] ? null : max($dates),
            'rates' => array_map(fn (array $entry) => $entry['rate'], $byQuote),
            'rate_dates' => array_map(fn (array $entry) => $entry['date'], $byQuote),
        ];
    }
}
