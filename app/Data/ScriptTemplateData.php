<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A tag a project can have crumb host: the catalogue service it belongs to
 * with that service's name and category, the vendor documentation its code
 * was taken from, and the parameters to fill.
 */
#[TypeScript]
final class ScriptTemplateData extends Data
{
    /**
     * @param  array<int, ScriptParameterData>  $parameters
     */
    public function __construct(
        public string $key,
        public string $name,
        public string $service,
        public string $serviceName,
        public string $category,
        public string $source,
        public ?string $note,
        #[DataCollectionOf(ScriptParameterData::class)]
        public array $parameters,
    ) {}
}
