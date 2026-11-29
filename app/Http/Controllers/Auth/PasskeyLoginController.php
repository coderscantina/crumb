<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\CompleteSignIn;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\PasskeyLoginRequest;
use App\Models\User;
use App\Services\Auth\PasskeyChallenge;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Passkeys\Actions\GenerateVerificationOptions;
use Laravel\Passkeys\Actions\VerifyPasskey;
use Laravel\Passkeys\Exceptions\InvalidPasskeyException;
use Webauthn\PublicKeyCredentialRequestOptions;

/**
 * Signs in with a discoverable passkey: no email first, the authenticator
 * says whose credential it is. The options ask for user verification and the
 * library refuses an assertion without it, so the passkey is something the
 * person has plus a PIN or biometric. That counts as two factors, and the
 * TOTP challenge of the password path is skipped.
 */
class PasskeyLoginController extends Controller
{
    public function __construct(
        private readonly PasskeyChallenge $challenge,
        private readonly CompleteSignIn $completeSignIn,
    ) {}

    public function options(Request $request, GenerateVerificationOptions $generate): JsonResponse
    {
        return response()->json([
            'options' => $this->challenge->issue($request->session(), PasskeyChallenge::LOGIN, $generate()),
        ]);
    }

    public function __invoke(PasskeyLoginRequest $request, VerifyPasskey $verify): JsonResponse
    {
        $options = $this->challenge->take($request->session(), PasskeyChallenge::LOGIN, PublicKeyCredentialRequestOptions::class);

        if ($options === null) {
            return response()->json([
                'message' => __('auth.passkey_expired'),
                'error_code' => 'PASSKEY_EXPIRED',
            ], 422);
        }

        try {
            $passkey = $verify($request->credential(), $options);
        } catch (InvalidPasskeyException) {
            return response()->json([
                'message' => __('auth.passkey_failed'),
                'error_code' => 'PASSKEY_FAILED',
            ], 422);
        }

        $user = $passkey->user;
        assert($user instanceof User);

        if (! $user->hasVerifiedEmail()) {
            return response()->json([
                'message' => __('auth.email_not_verified'),
                'error_code' => 'EMAIL_NOT_VERIFIED',
            ], 409);
        }

        Auth::guard('web')->login($user, $request->boolean('remember'));
        $this->completeSignIn->execute($request, $user, ['method' => 'passkey']);

        return response()->json(['message' => __('auth.login_successful')]);
    }
}
