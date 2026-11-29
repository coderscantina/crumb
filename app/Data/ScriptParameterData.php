<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One value an agency fills for a script template, such as a measurement
 * ID. `pattern` is the regular expression the value must match, `example`
 * a value that does.
 */
#[TypeScript]
final class ScriptParameterData extends Data
{
    public function __construct(
        public string $key,
        public string $label,
        public string $pattern,
        public string $example,
        public ?string $default = null,
    ) {}
}
