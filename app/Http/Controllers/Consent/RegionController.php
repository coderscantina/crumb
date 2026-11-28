<?php

declare(strict_types=1);

namespace App\Http\Controllers\Consent;

use App\Http\Controllers\Controller;
use App\Services\Geo\RegionLookup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * `GET <endpoint>/region`: the visitor's consent region for the runtime of a
 * project with region overrides, when no CDN told it (consent model, regions
 * and geo). Stateless like the beacon route; the address is looked up and
 * forgotten, never stored or logged.
 */
class RegionController extends Controller
{
    public function __invoke(Request $request, RegionLookup $lookup): JsonResponse
    {
        return response()->json(['region' => $lookup->region((string) $request->ip())], 200, [
            'Access-Control-Allow-Origin' => '*',
            'Cache-Control' => 'no-store',
        ]);
    }
}
