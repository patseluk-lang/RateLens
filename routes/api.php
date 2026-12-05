<?php

use App\Http\Controllers\Api\V1\AnalysisController;
use App\Http\Controllers\Api\V1\CurrencyController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\RateController;
use App\Http\Middleware\ThrottleUnlessCacheIsDown;
use Illuminate\Support\Facades\Route;

// Health is not rate limited, so monitoring can poll it without ever getting 429.
Route::get('/v1/health', HealthController::class);

Route::prefix('v1')->middleware(ThrottleUnlessCacheIsDown::class.':60,1')->group(function () {
    Route::get('/currencies', [CurrencyController::class, 'index']);
    Route::get('/rates/latest', [RateController::class, 'latest']);
    Route::get('/rates/historical', [RateController::class, 'historical']);
    Route::get('/rates/timeseries', [RateController::class, 'timeseries']);
    Route::get('/convert', [RateController::class, 'convert']);
    Route::get('/analysis/change', [AnalysisController::class, 'change']);
});
