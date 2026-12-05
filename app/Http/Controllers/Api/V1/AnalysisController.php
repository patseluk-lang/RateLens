<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Exceptions\RateNotFoundException;
use App\Services\RateService;
use App\Support\Decimal;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AnalysisController extends Controller
{
    public function change(Request $request, RateService $rates)
    {
        foreach (['base', 'quote'] as $key) {
            if (is_string($request->input($key))) {
                $request->merge([$key => strtoupper($request->input($key))]);
            }
        }

        $validated = $request->validate([
            'base' => ['required', 'regex:/^[A-Z0-9]{3}$/'],
            'quote' => ['required', 'regex:/^[A-Z0-9]{3}$/', 'different:base'],
            'start_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date', 'before_or_equal:tomorrow'],
        ]);

        if (Carbon::parse($validated['start_date'])->diffInDays(Carbon::parse($validated['end_date'])) > 3652) {
            abort(422, 'Date range cannot exceed 10 years.');
        }

        $result = $rates->timeseries($validated['start_date'], $validated['end_date'], $validated['base'], $validated['quote']);
        $observations = $result['data'];

        if (count($observations) < 2) {
            throw new RateNotFoundException('At least two observations are required for analysis.');
        }

        $first = $observations[0];
        $last = $observations[array_key_last($observations)];
        $values = array_column($observations, 'rate');
        $sum = array_reduce($values, fn (string $carry, string $value) => bcadd($carry, $value, 12), '0');
        $absolute = bcsub($last['rate'], $first['rate'], 12);
        $percent = Decimal::roundHalfUp(bcdiv(bcmul($absolute, '100', 12), $first['rate'], 20), 8);

        return response()->json([
            'data' => [
                'base' => $validated['base'],
                'quote' => $validated['quote'],
                'start_date' => $validated['start_date'],
                'end_date' => $validated['end_date'],
                'first_rate' => $first['rate'],
                'first_rate_date' => $first['date'],
                'last_rate' => $last['rate'],
                'last_rate_date' => $last['date'],
                'absolute_change' => $absolute,
                'percent_change' => $percent,
                'min_rate' => min($values),
                'max_rate' => max($values),
                'average_rate' => Decimal::roundHalfUp(bcdiv($sum, (string) count($values), 20), 12),
                'observations' => count($values),
            ],
            'meta' => ['source' => 'Frankfurter', 'stale' => $result['stale']],
        ]);
    }
}
