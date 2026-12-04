<?php

use App\Http\Controllers\Api\V1\AnalysisController;
use App\Http\Controllers\Api\V1\CurrencyController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\RateController;
use Illuminate\Support\Facades\Route;

// Health stays outside the rate limiter: the limiter stores its counters in Redis,
// so with Redis down it would fail before the health check could report the outage.
Route::get('/v1/health', HealthController::class);

Route::prefix('v1')->middleware('throttle:60,1')->group(function () {
    Route::get('/currencies', [CurrencyController::class, 'index']);
    Route::get('/rates/latest', [RateController::class, 'latest']);
    Route::get('/rates/historical', [RateController::class, 'historical']);
    Route::get('/rates/timeseries', [RateController::class, 'timeseries']);
    Route::get('/convert', [RateController::class, 'convert']);
    Route::get('/analysis/change', [AnalysisController::class, 'change']);
});
