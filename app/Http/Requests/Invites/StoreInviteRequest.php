<?php

declare(strict_types=1);

namespace App\Http\Requests\Invites;

use App\Models\Role;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInviteRequest extends FormRequest
{
    /**
     * The client role comes with a client, from the client page only. Nobody
     * invites a role above their own, so an admin cannot invite an owner and
     * take the team over.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email:rfc', 'max:255', 'unique:users,email'],
            'role' => ['required', 'string', 'exists:roles,key', Rule::notIn([Role::CLIENT]), $this->notAboveOwnRole(...)],
        ];
    }

    private function notAboveOwnRole(string $attribute, mixed $value, Closure $fail): void
    {
        $inviter = $this->user();

        if ($inviter === null || $inviter->is_root || ! is_string($value)) {
            return;
        }

        $invited = Role::query()->where('key', $value)->value('level');

        if ($invited !== null && $invited > ($inviter->role->level ?? 0)) {
            $fail(__('teams.role_above_own'));
        }
    }
}
