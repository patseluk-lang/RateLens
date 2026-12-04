<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

class HealthController extends Controller
{
    public function __invoke()
    {
        $checks = ['app' => 'ok', 'database' => 'ok', 'redis' => 'ok'];

        try {
            DB::select('select 1');
        } catch (Throwable) {
            $checks['database'] = 'unavailable';
        }

        try {
            Redis::connection()->ping();
        } catch (Throwable) {
            $checks['redis'] = 'unavailable';
        }

        $healthy = $checks['database'] === 'ok' && $checks['redis'] === 'ok';

        return response()->json(['data' => $checks], $healthy ? 200 : 503);
    }
}
