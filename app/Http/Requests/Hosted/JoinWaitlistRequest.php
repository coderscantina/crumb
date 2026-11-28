<?php

declare(strict_types=1);

namespace App\Http\Requests\Hosted;

use App\Rules\BoundedString;
use Illuminate\Foundation\Http\FormRequest;

final class JoinWaitlistRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'name' => [new BoundedString(1, 128)],
            'agency' => [new BoundedString(1, 128)],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
