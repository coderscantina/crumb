<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A shipped locale source (locales/README.md), for the texts editor to show
 * what an empty override falls back to. `reviewed` false is labelled.
 */
#[TypeScript]
final class LocaleSourceData extends Data
{
    /**
     * @param  array<string, string>  $banner
     * @param  array<string, array{name: string, description: string}>  $categories
     * @param  array<string, array{description: string}>  $services
     */
    public function __construct(
        public string $locale,
        public bool $reviewed,
        #[LiteralTypeScriptType('Record<string, string>')]
        public array $banner,
        #[LiteralTypeScriptType('Record<string, { name: string, description: string }>')]
        public array $categories,
        #[LiteralTypeScriptType('Record<string, { description: string }>')]
        public array $services,
    ) {}
}
