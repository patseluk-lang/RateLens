<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\CurrencyCatalogService;
use Illuminate\Http\Request;

class CurrencyController extends Controller
{
    public function index(Request $request, CurrencyCatalogService $catalog)
    {
        $validated = $request->validate(['search' => ['nullable', 'string', 'max:40']]);

        $result = $catalog->all($validated['search'] ?? null);

        return response()->json([
            'data' => $result['currencies'],
            'meta' => ['source' => 'Frankfurter', 'stale' => $result['stale']],
        ]);
    }
}
