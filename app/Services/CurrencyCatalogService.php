<?php

namespace App\Services;

use App\Exceptions\UpstreamUnavailableException;
use App\Models\Currency;
use Illuminate\Support\Facades\Cache;
use Throwable;

class CurrencyCatalogService
{
    public function __construct(private readonly FrankfurterClient $client)
    {
    }

    public function all(?string $search = null): array
    {
        $key = 'ratelens.currencies.v1';
        $stale = false;
        try {
            $currencies = Cache::get($key);
        } catch (Throwable) {
            $currencies = null;
        }

        if (! is_array($currencies)) {
            try {
                $currencies = $this->normalize($this->client->currencies());
                $this->store($currencies);
                try {
                    Cache::put($key, $currencies, now()->addSeconds(config('services.frankfurter.currency_ttl', 86400)));
                } catch (Throwable) {
                    // The database and provider remain usable if Redis is temporarily down.
                }
            } catch (Throwable $exception) {
                $stale = true;
                $currencies = Currency::query()->orderBy('code')->get(['code', 'name'])
                    ->map(fn (Currency $currency) => ['code' => $currency->code, 'name' => $currency->name])
                    ->all();

                if ($currencies === []) {
                    throw new UpstreamUnavailableException(previous: $exception);
                }
            }
        }

        if ($search !== null) {
            $needle = mb_strtolower($search);
            $currencies = array_values(array_filter($currencies, fn (array $currency) =>
                str_contains(mb_strtolower($currency['code']), $needle)
                || str_contains(mb_strtolower($currency['name']), $needle)));
        }

        return ['currencies' => $currencies, 'stale' => $stale];
    }

    public function ensureCodes(array $codes): void
    {
        $now = now();
        $rows = [];

        foreach (array_unique($codes) as $code) {
            if ($code !== '') {
                $rows[] = ['code' => strtoupper($code), 'name' => strtoupper($code), 'created_at' => $now, 'updated_at' => $now];
            }
        }

        if ($rows !== []) {
            Currency::query()->upsert($rows, ['code'], ['updated_at']);
        }
    }

    private function normalize(array $payload): array
    {
        $currencies = [];

        foreach ($payload as $key => $value) {
            if (is_array($value)) {
                $code = strtoupper((string) ($value['code'] ?? $value['iso_code'] ?? $key));
                $name = (string) ($value['name'] ?? $value['description'] ?? $code);
            } else {
                $code = strtoupper((string) $key);
                $name = (string) $value;
            }

            if (preg_match('/^[A-Z0-9]{3}$/', $code) === 1) {
                $currencies[] = ['code' => $code, 'name' => $name];
            }
        }

        usort($currencies, fn (array $a, array $b) => $a['code'] <=> $b['code']);

        return $currencies;
    }

    private function store(array $currencies): void
    {
        $now = now();
        $rows = array_map(fn (array $currency) => [
            ...$currency,
            'last_synced_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ], $currencies);

        Currency::query()->upsert($rows, ['code'], ['name', 'last_synced_at', 'updated_at']);
    }
}
