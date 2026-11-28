<?php

declare(strict_types=1);

namespace App\Http\Requests\Invites;

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInviteRequest extends FormRequest
{
    /**
     * The client role comes with a client, from the client page only.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email:rfc', 'max:255', 'unique:users,email'],
            'role' => ['required', 'string', 'exists:roles,key', Rule::notIn([Role::CLIENT])],
        ];
    }
}
