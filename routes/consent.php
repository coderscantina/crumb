<?php

declare(strict_types=1);

use App\Http\Controllers\Consent\BeaconController;
use App\Http\Controllers\Consent\RegionController;
use Illuminate\Support\Facades\Route;

/*
| The visitor path (decision 0004): what client sites call. Loaded outside the
| web group, so no session starts, no cookie is set or read and nothing
| authenticates; only the global middleware runs. The beacon route limits
| itself per project (RecordConsent).
*/

Route::post('api/consent', BeaconController::class)->name('consent.beacon');
Route::get('api/consent/region', RegionController::class)->name('consent.region');
