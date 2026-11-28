<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A project's categories in display order, and its services. */
#[TypeScript]
final class ProjectServicesData extends Data
{
    /**
     * @param  array<int, CategoryData>  $categories
     * @param  array<int, ServiceData>  $services
     */
    public function __construct(
        #[DataCollectionOf(CategoryData::class)]
        public array $categories,
        #[DataCollectionOf(ServiceData::class)]
        public array $services,
    ) {}
}
