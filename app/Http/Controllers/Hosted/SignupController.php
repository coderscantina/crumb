<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hosted;

use App\Actions\Hosted\CompleteSignup;
use App\Actions\Hosted\JoinWaitlist;
use App\Data\PublicSignupData;
use App\Data\UserData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Hosted\CompleteSignupRequest;
use App\Http\Requests\Hosted\JoinWaitlistRequest;
use App\Http\Requests\Hosted\SignupTokenRequest;
use App\Models\Signup;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/**
 * Hosted crumb's way in (decision 0013): join the waitlist, then complete
 * the signup an operator's invite links to. Session-free and throttled; the
 * routes exist only while CRUMB_HOSTED is on.
 */
final class SignupController extends Controller
{
    /** 202 whether or not the address was known, so it cannot be probed. */
    public function join(JoinWaitlistRequest $request, JoinWaitlist $join): Response
    {
        /** @var array{email: string, name: string, agency: string, note?: string|null} $input */
        $input = $request->validated();
        $join->execute($input);

        return response()->noContent(202);
    }

    /** Token-gated: without the token from the mail the signup does not exist. */
    public function show(SignupTokenRequest $request, Signup $signup): PublicSignupData
    {
        abort_unless($signup->isOpen() && $signup->tokenMatches($request->string('token')->toString()), 404);

        return PublicSignupData::fromModel($signup, User::query()->where('email', $signup->email)->exists());
    }

    public function complete(CompleteSignupRequest $request, Signup $signup, CompleteSignup $complete): JsonResponse
    {
        /** @var User|null $existing */
        $existing = $request->user();
        $registration = $existing === null
            ? ['name' => $request->string('name')->toString(), 'password' => $request->string('password')->toString()]
            : null;

        $user = $complete->execute($signup, $request->string('token')->toString(), $request->string('agency')->toString(), $existing, $registration);

        if ($existing === null) {
            Auth::guard('web')->login($user);
            $request->session()->regenerate();
        }

        return response()->json(['user' => UserData::fromModel($user->load('role'))], 201);
    }
}
