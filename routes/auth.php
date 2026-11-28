<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\MeController;
use App\Http\Controllers\Auth\PasswordConfirmController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\Hosted\DpaController;
use App\Http\Controllers\Hosted\SignupController;
use Illuminate\Support\Facades\Route;

// Session-cookie auth for the SPA. `/auth/csrf-cookie` is Sanctum's.
Route::prefix('auth')->name('auth.')->middleware('web')->group(function (): void {
    Route::middleware('throttle:auth')->group(function (): void {
        Route::post('login', LoginController::class)->name('login');
        Route::post('register', RegisterController::class)->name('register');
        Route::post('password/forgot', [PasswordResetController::class, 'forgot'])->name('password.forgot');
        Route::post('password/reset', [PasswordResetController::class, 'reset'])->name('password.reset');
    });

    Route::get('email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:auth'])
        ->name('verification.verify');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('me', MeController::class)->name('me');
        Route::post('logout', LogoutController::class)->name('logout');
        Route::post('email/resend', [EmailVerificationController::class, 'resend'])
            ->middleware('throttle:auth')
            ->name('verification.resend');
        // Hosted crumb's DPA step. Outside app.access, which refuses a team
        // that has not accepted the current version (docs/hosted.md).
        Route::middleware('hosted')->group(function (): void {
            Route::get('dpa', [DpaController::class, 'show'])->name('dpa.show');
            Route::post('dpa', [DpaController::class, 'accept'])->middleware('throttle:sensitive')->name('dpa.accept');
        });

        Route::post('password/confirm', PasswordConfirmController::class)
            ->middleware('throttle:sensitive')
            ->name('password.confirm');

        // Everything that hands out or takes away a second factor has to prove
        // the session belongs to the account owner: a fresh password
        // confirmation.
        Route::prefix('2fa')->name('2fa.')->middleware(['throttle:sensitive'])->group(function (): void {
            Route::post('setup', [TwoFactorController::class, 'setup'])->middleware('password.confirmed')->name('setup');
            Route::post('confirm', [TwoFactorController::class, 'confirm'])->middleware('password.confirmed')->name('confirm');
            Route::post('disable', [TwoFactorController::class, 'disable'])->middleware('password.confirmed')->name('disable');
            Route::post('backup-codes', [TwoFactorController::class, 'regenerateBackupCodes'])->middleware('password.confirmed')->name('backup-codes');
        });
    });
});

// Hosted crumb's way in: the waitlist and the token-gated signup an
// operator's invite links to (decision 0013). Session-optional, throttled,
// and a 404 unless CRUMB_HOSTED is on.
Route::prefix('auth')->name('auth.')->middleware(['web', 'hosted', 'throttle:public'])->group(function (): void {
    Route::post('waitlist', [SignupController::class, 'join'])->name('waitlist');
    Route::get('signups/{signup}', [SignupController::class, 'show'])->name('signups.show');
    Route::post('signups/{signup}', [SignupController::class, 'complete'])->name('signups.complete');
});
