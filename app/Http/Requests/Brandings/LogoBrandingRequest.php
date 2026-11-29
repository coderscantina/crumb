<?php

declare(strict_types=1);

namespace App\Http\Requests\Brandings;

use Illuminate\Foundation\Http\FormRequest;

final class LogoBrandingRequest extends FormRequest
{
    /**
     * Raster only, read from the bytes and the name: SVG is a document that
     * can carry script, so it is refused like on any attachment. 512 KB and
     * 2048 px are plenty for a mark shown at 28 px and in mail headers.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'logo' => [
                'required',
                'file',
                'mimes:png,webp,jpg,jpeg',
                'extensions:png,webp,jpg,jpeg',
                'max:512',
                'dimensions:max_width=2048,max_height=2048',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['logo.dimensions' => __('branding.logo_dimensions')];
    }
}
