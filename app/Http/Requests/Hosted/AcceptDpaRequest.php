<?php

declare(strict_types=1);

namespace App\Http\Requests\Hosted;

use App\Support\Hosted;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The version the person read. A DPA that changed while the page was open
 * is refused, so nobody accepts a text they were not shown.
 */
final class AcceptDpaRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'version' => ['required', 'string', Rule::in([Hosted::dpaVersion()])],
            'accept' => ['accepted'],
        ];
    }
}
