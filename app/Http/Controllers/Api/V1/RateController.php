<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Exceptions\RateNotFoundException;
use App\Services\CurrencyCatalogService;
use App\Services\RateService;
use App\Support\Decimal;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;

class RateController extends Controller
{
    public function latest(Request $request, RateService $rates)
    {
        $this->normalize($request);
        $validated = $request->validate([
            'base' => ['required', 'regex:/^[A-Z0-9]{3}$/'],
            'symbols' => ['nullable', 'string', 'max:250'],
        ]);
        $symbols = $this->symbols($validated['symbols'] ?? null);
        $result = $rates->latest($validated['base'], $symbols);

        return $this->response($result);
    }

    public function historical(Request $request, RateService $rates)
    {
        $this->normalize($request);
        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'base' => ['required', 'regex:/^[A-Z0-9]{3}$/'],
            'symbols' => ['nullable', 'string', 'max:250'],
        ]);
        $symbols = $this->symbols($validated['symbols'] ?? null);
        $result = $rates->historical($validated['date'], $validated['base'], $symbols);

        return $this->response($result);
    }

    public function timeseries(Request $request, RateService $rates)
    {
        $this->normalize($request);
        $validated = $request->validate([
            'start_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date', 'before_or_equal:tomorrow'],
            'base' => ['required', 'regex:/^[A-Z0-9]{3}$/'],
            'symbols' => ['required', 'string', 'max:3', 'regex:/^[A-Z0-9]{3}$/'],
        ]);
        $end = $validated['end_date'] ?? now()->toDateString();
        $this->ensurePeriod($validated['start_date'], $end);
        $result = $rates->timeseries($validated['start_date'], $end, $validated['base'], $validated['symbols']);

        return response()->json([
            'data' => ['base' => $validated['base'], 'quote' => $validated['symbols'], 'rates' => $result['data']],
            'meta' => ['source' => 'Frankfurter', 'stale' => $result['stale']],
        ]);
    }

    public function convert(Request $request, RateService $rates, CurrencyCatalogService $catalog)
    {
        $this->normalize($request);
        $validated = $request->validate([
            'from' => ['required', 'regex:/^[A-Z0-9]{3}$/'],
            'to' => ['required', 'regex:/^[A-Z0-9]{3}$/'],
            'amount' => ['required', 'numeric', 'min:0', 'max:1000000000000', 'regex:/^(?:0|[1-9][0-9]{0,12})(?:\\.[0-9]{1,8})?$/'],
            'date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'precision' => ['nullable', 'integer', 'min:0', 'max:8'],
        ]);
        $from = $validated['from'];
        $to = $validated['to'];
        $amount = $validated['amount'];
        $precision = (int) ($validated['precision'] ?? 2);

        if ($from === $to) {
            // No rate is needed, but the code must still be a real currency.
            $known = $catalog->all();

            if (! in_array($from, array_column($known['currencies'], 'code'), true)) {
                throw new RateNotFoundException('Currency was not found.');
            }

            $rate = '1.000000000000';
            $date = $validated['date'] ?? now()->toDateString();
            $stale = $known['stale'];
        } else {
            $result = isset($validated['date'])
                ? $rates->historical($validated['date'], $from, [$to])
                : $rates->latest($from, [$to]);
            $rate = $result['data']['rates'][$to] ?? null;
            $date = $result['data']['rate_dates'][$to] ?? $result['data']['date'] ?? null;
            $stale = $result['stale'];
        }

        if ($rate === null) {
            throw new RateNotFoundException('Currency pair was not found.');
        }

        $converted = Decimal::roundHalfUp(bcmul($amount, $rate, 13), $precision);

        return response()->json([
            'data' => [
                'from' => $from,
                'to' => $to,
                'amount' => $amount,
                'rate' => $rate,
                'converted_amount' => $converted,
                'date' => $date,
            ],
            'meta' => ['source' => 'Frankfurter', 'stale' => $stale],
        ]);
    }

    private function response(array $result)
    {
        return response()->json([
            'data' => $result['data'],
            'meta' => ['source' => 'Frankfurter', 'stale' => $result['stale']],
        ]);
    }

    private function normalize(Request $request): void
    {
        foreach (['base', 'symbols', 'from', 'to'] as $key) {
            if (is_string($request->input($key))) {
                $request->merge([$key => strtoupper($request->input($key))]);
            }
        }
    }

    private function symbols(?string $symbols): array
    {
        if ($symbols === null || trim($symbols) === '') {
            return [];
        }

        $codes = array_values(array_unique(array_map('trim', explode(',', $symbols))));
        Validator::make(['symbols' => $codes], [
            'symbols' => ['array', 'max:50'],
            'symbols.*' => ['required', 'regex:/^[A-Z0-9]{3}$/'],
        ])->validate();

        return $codes;
    }

    private function ensurePeriod(string $start, string $end): void
    {
        if (Carbon::parse($start)->diffInDays(Carbon::parse($end)) > 3652) {
            abort(422, 'Date range cannot exceed 10 years.');
        }
    }
}
