<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A project compiled as the next publish would write it: the config the
 * preview hands the real runtime, the locale files, what blocks a publish,
 * and whether publishing now asks visitors again.
 */
#[TypeScript]
final class PreviewData extends Data
{
    /**
     * @param  array<int, string>  $problems  translation keys
     */
    public function __construct(
        #[LiteralTypeScriptType('import("../../../packages/runtime/src/contract").Config')]
        public object $config,
        #[LiteralTypeScriptType('Record<string, import("../../../packages/runtime/src/contract").LocaleFile>')]
        public object $locales,
        public array $problems,
        public bool $asksAgain,
        public int $nextVersion,
    ) {}
}
