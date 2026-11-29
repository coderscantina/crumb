<?php

declare(strict_types=1);

namespace App\Rules;

use App\Support\Brand;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A `#rrggbb` accent that white or near-black text reads on at 4.5:1. */
class UsableAccent implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match(Brand::ACCENT_PATTERN, $value) !== 1) {
            $fail('branding.accent_format')->translate();

            return;
        }

        if (! Brand::usableAccent($value)) {
            $fail('branding.accent_contrast')->translate();
        }
    }
}
