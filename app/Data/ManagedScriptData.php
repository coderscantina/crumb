<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\ManagedScript;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A tag crumb hosts for a project: the script template, the service it runs
 * with and the project's parameters for it.
 */
#[TypeScript]
final class ManagedScriptData extends Data
{
    /**
     * @param  array<string, string>  $parameters
     */
    public function __construct(
        public string $id,
        public string $serviceId,
        public string $template,
        public array $parameters,
        public int $version,
    ) {}

    public static function fromModel(ManagedScript $managedScript): self
    {
        return new self(
            id: $managedScript->id,
            serviceId: $managedScript->service_id,
            template: $managedScript->template,
            parameters: $managedScript->parameters,
            version: $managedScript->currentVersion(),
        );
    }
}
