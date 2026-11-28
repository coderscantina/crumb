<?php

declare(strict_types=1);

use App\Http\Controllers\Scanner\ScanJobController;
use App\Http\Controllers\Scanner\ScanResultController;
use Illuminate\Support\Facades\Route;

// Machine endpoints under /api without a session or CSRF: callers bring
// their own credential. The SPA routes are in app.php.

// The scanner worker (docs/contracts/scanner-protocol.md), authenticated by
// an installation token, its results signed with the installation secret.
Route::prefix('scanner')->name('scanner.')->middleware('throttle:public')->group(function (): void {
    Route::get('jobs', ScanJobController::class)->name('jobs');
    Route::post('results', ScanResultController::class)->name('results');
});
