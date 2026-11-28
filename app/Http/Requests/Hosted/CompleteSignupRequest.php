<?php

declare(strict_types=1);

namespace App\Http\Requests\Hosted;

use App\Rules\BoundedString;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * The agency names the new team. A visitor without a session also names the
 * account and sets its password; a signed-in person with the invited address
 * sends the token and the agency only.
 */
final class CompleteSignupRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $registering = $this->user() === null;

        return [
            'token' => ['required', 'string', 'size:48'],
            'agency' => [new BoundedString(1, 128)],
            'name' => $registering ? [new BoundedString(1, 128)] : ['prohibited'],
            'password' => $registering ? ['required', 'confirmed', Password::defaults()] : ['prohibited'],
        ];
    }
}
