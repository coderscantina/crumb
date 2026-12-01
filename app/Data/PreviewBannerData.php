<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A banner as a publication holds it, for the live and proposed banner side
 * by side: its config and the texts of its default language.
 */
#[TypeScript]
final class PreviewBannerData extends Data
{
    public function __construct(
        #[LiteralTypeScriptType('import("../../../packages/runtime/src/contract").Config')]
        public object $config,
        #[LiteralTypeScriptType('import("../../../packages/runtime/src/contract").LocaleFile')]
        public object $texts,
    ) {}

    public static function of(object $config, object $locales): self
    {
        $default = $config->locales->default;

        return new self($config, $locales->{$default});
    }
}
