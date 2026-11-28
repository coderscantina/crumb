<?php

declare(strict_types=1);

namespace App\Http\Requests\Locales;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The texts a person checked in one translation, by path. Who may send it
 * is the controller's check; the paths and placeholders are the action's.
 */
final class CheckTranslationRequest extends FormRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'texts' => ['required', 'array', 'min:1', 'max:500'],
            'texts.*' => ['required', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function texts(): array
    {
        /** @var array<string, string> */
        return $this->validated('texts');
    }
}
