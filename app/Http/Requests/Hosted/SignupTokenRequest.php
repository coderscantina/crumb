<?php

declare(strict_types=1);

namespace App\Http\Requests\Hosted;

use Illuminate\Foundation\Http\FormRequest;

final class SignupTokenRequest extends FormRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return ['token' => ['required', 'string', 'size:48']];
    }
}
