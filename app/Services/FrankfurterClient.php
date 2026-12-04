<?php

namespace App\Services;

use App\Exceptions\RateNotFoundException;
use App\Exceptions\UpstreamUnavailableException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Throwable;

class FrankfurterClient
{
    public function rates(array $query): array
    {
        return $this->get('/rates', $query);
    }

    public function currencies(): array
    {
        return $this->get('/currencies');
    }

    private function get(string $path, array $query = []): array
    {
        $response = Http::acceptJson()
            ->timeout(config('services.frankfurter.timeout', 5))
            ->retry(
                config('services.frankfurter.retries', 2),
                150,
                fn (Throwable $exception) => $this->isTransient($exception),
                throw: false,
            )
            ->get(rtrim(config('services.frankfurter.base_url'), '/').$path, $query);

        if (in_array($response->status(), [400, 404, 422], true)) {
            throw new RateNotFoundException('Frankfurter did not find the requested currency or rate.');
        }

        if (! $response->successful()) {
            throw new UpstreamUnavailableException('Frankfurter returned an unsuccessful response.');
        }

        $payload = $response->json();

        if (! is_array($payload)) {
            throw new UpstreamUnavailableException('Frankfurter returned an invalid response.');
        }

        return $payload;
    }

    /**
     * Only network failures, rate limiting and server errors are worth retrying.
     * A 4xx answer will not change on the next attempt.
     */
    private function isTransient(Throwable $exception): bool
    {
        if ($exception instanceof ConnectionException) {
            return true;
        }

        if ($exception instanceof RequestException) {
            $status = $exception->response->status();

            return $status === 429 || $status >= 500;
        }

        return false;
    }
}
