<?php

declare(strict_types=1);

namespace App\Http\Requests\Teams;

use App\Rules\BoundedString;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateTeamRequest extends FormRequest
{
    /**
     * Keys are the data class's property names, so the client can send the
     * shape it already has a type for. BoundedString rather than
     * `required|string|max:` on a required string: Laravel skips
     * non-implicit rules on a blank string, so "" would slip through.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => [new BoundedString(1, 255)],
        ];
    }
}
