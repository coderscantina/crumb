<?php

declare(strict_types=1);

namespace App\Rules;

use App\Support\LocaleSources;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A locale crumb ships texts for (locales/<locale>.json). */
class ShippedLocale implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! app(LocaleSources::class)->has($value)) {
            $fail('validation.in')->translate();
        }
    }
}
