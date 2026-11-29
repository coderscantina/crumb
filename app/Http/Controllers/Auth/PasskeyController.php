<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Data\PasskeyData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RenamePasskeyRequest;
use App\Http\Requests\Auth\StorePasskeyRequest;
use App\Models\Passkey;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Services\Account\SecurityLog;
use App\Services\Auth\PasskeyChallenge;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Passkeys\Actions\DeletePasskey;
use Laravel\Passkeys\Actions\GenerateRegistrationOptions;
use Laravel\Passkeys\Actions\StorePasskey;
use Laravel\Passkeys\Exceptions\InvalidPasskeyException;
use Webauthn\Exception\WebauthnException;
use Webauthn\PublicKeyCredentialCreationOptions;

/**
 * The account's passkeys. Adding and removing one is a credential change
 * and sits behind a fresh password confirmation (routes/auth.php); renaming
 * is not.
 */
class PasskeyController extends Controller
{
    public function __construct(
        private readonly PasskeyChallenge $challenge,
        private readonly SecurityLog $securityLog,
    ) {}

    /**
     * @return array<int, PasskeyData>
     */
    public function index(Request $request): array
    {
        /** @var User $user */
        $user = $request->user();

        return Passkey::query()
            ->where('user_id', $user->id)
            ->latest()
            ->get()
            ->map(fn (Passkey $passkey): PasskeyData => PasskeyData::fromModel($passkey))
            ->all();
    }

    /**
     * Creation options: a discoverable credential with user verification, no
     * attestation, and the account's own passkeys excluded so one
     * authenticator is not registered twice.
     */
    public function options(Request $request, GenerateRegistrationOptions $generate): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'options' => $this->challenge->issue($request->session(), PasskeyChallenge::REGISTER, $generate($user)),
        ]);
    }

    public function store(StorePasskeyRequest $request, StorePasskey $store): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $options = $this->challenge->take($request->session(), PasskeyChallenge::REGISTER, PublicKeyCredentialCreationOptions::class);

        if ($options === null) {
            return response()->json([
                'message' => __('auth.passkey_expired'),
                'error_code' => 'PASSKEY_EXPIRED',
            ], 422);
        }

        try {
            /** @var Passkey $passkey */
            $passkey = $store($user, $request->string('name')->toString(), $request->credential(), $options);
        } catch (InvalidPasskeyException|WebauthnException) {
            return response()->json([
                'message' => __('auth.passkey_invalid'),
                'error_code' => 'PASSKEY_INVALID',
            ], 422);
        }

        $this->securityLog->record($user, SecurityEvent::PASSKEY_ADDED, ['name' => $passkey->name]);

        return response()->json(PasskeyData::fromModel($passkey), 201);
    }

    public function update(RenamePasskeyRequest $request, Passkey $passkey): PasskeyData
    {
        $this->ensureOwned($request, $passkey);

        $passkey->name = $request->string('name')->toString();
        $passkey->save();

        return PasskeyData::fromModel($passkey);
    }

    public function destroy(Request $request, Passkey $passkey, DeletePasskey $delete): Response
    {
        $user = $this->ensureOwned($request, $passkey);

        $delete($user, $passkey);
        $this->securityLog->record($user, SecurityEvent::PASSKEY_REMOVED, ['name' => $passkey->name]);

        return response()->noContent();
    }

    /** Another account's passkey is a 404, the same as one that does not exist. */
    private function ensureOwned(Request $request, Passkey $passkey): User
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($passkey->user_id === $user->id, 404);

        return $user;
    }
}
