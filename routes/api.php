<?php

declare(strict_types=1);

use App\Http\Controllers\Scanner\ScanJobController;
use App\Http\Controllers\Scanner\ScanResultController;
use App\Http\Controllers\Scans\ShowScanReportController;
use Illuminate\Support\Facades\Route;

// Machine endpoints under /api without a session or CSRF: callers bring
// their own credential. The SPA routes are in app.php.

// The scanner worker (docs/contracts/scanner-protocol.md), authenticated by
// an installation token, its results signed with the installation secret.
Route::prefix('scanner')->name('scanner.')->middleware('throttle:public')->group(function (): void {
    Route::get('jobs', ScanJobController::class)->name('jobs');
    Route::post('results', ScanResultController::class)->name('results');
});

// A finished scan's report for whoever holds its signed, expiring link
// (docs/scanning.md#reports). No session: the signature is the credential.
Route::get('scan-reports/{scan}', ShowScanReportController::class)
    ->middleware(['signed', 'throttle:public'])
    ->name('scan-reports.show');
