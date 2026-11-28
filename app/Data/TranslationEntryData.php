<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\TranslationState;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One text of a translation beside the DE and EN source it is made from.
 * `stale` is true when the source changed since, or the text is missing.
 */
#[TypeScript]
final class TranslationEntryData extends Data
{
    public function __construct(
        public string $path,
        public string $de,
        public string $en,
        public ?string $text,
        public ?TranslationState $state,
        public bool $stale,
    ) {}
}
