<?php

declare(strict_types=1);

namespace App\Http\Controllers\Scanner;

use App\Actions\Scanning\IngestScanResult;
use App\Actions\Scanning\ValidateScanResult;
use App\Enums\ScanStatus;
use App\Models\Scan;
use App\Models\ScannerInstallation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * POST /api/scanner/results: takes a worker's result. The body must carry
 * `X-Crumb-Signature`, the HMAC-SHA256 of the exact bytes with the
 * installation's secret in hex, and answer a scan this installation claimed
 * and has not answered yet. A tampered body, a replay or a result for
 * someone else's claim is refused before anything is stored.
 */
final class ScanResultController
{
    public function __invoke(Request $request, ValidateScanResult $validate, IngestScanResult $ingest): JsonResponse|Response
    {
        $installation = ScannerInstallation::forToken((string) $request->bearerToken());

        if ($installation === null) {
            return response()->json(['message' => 'Unknown scanner token.'], 401);
        }

        if (! $installation->signed($request->getContent(), (string) $request->header('X-Crumb-Signature'))) {
            return response()->json(['message' => 'The signature does not match the body.'], 401);
        }

        $job = $request->json('job');
        $scan = is_string($job) ? Scan::query()->withoutTeamScope()->with('project')->find(strtolower($job)) : null;

        if ($scan === null || $scan->installation_id !== $installation->id) {
            return response()->json(['message' => 'This installation has no claim on that job.'], 404);
        }

        if ($scan->status !== ScanStatus::Running) {
            return response()->json(['message' => 'That job already has a result.'], 409);
        }

        $ingest->execute($scan, $validate->execute($scan, $request->json()->all()));

        return response()->noContent();
    }
}
