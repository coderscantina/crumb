<?php

declare(strict_types=1);

namespace App\Http\Controllers\Scanner;

use App\Actions\Scanning\ClaimScan;
use App\Models\ScannerInstallation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * GET /api/scanner/jobs: claims the oldest waiting scan for the worker that
 * asks and answers its `$defs/ScanJob`, or 204 when nothing waits. The
 * installation token is the only credential; there is no session.
 */
final class ScanJobController
{
    public function __invoke(Request $request, ClaimScan $claim): JsonResponse|Response
    {
        $installation = ScannerInstallation::forToken((string) $request->bearerToken());

        if ($installation === null) {
            return response()->json(['message' => 'Unknown scanner token.'], 401);
        }

        $installation->fill(['last_seen_at' => now()])->save();
        $scan = $claim->next($installation);

        return $scan === null ? response()->noContent() : response()->json($scan->job());
    }
}
