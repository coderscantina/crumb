<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\ProjectCopyGroup;
use App\Rules\BoundedString;
use App\Rules\Domain;
use App\Rules\ShippedLocale;
use Illuminate\Validation\Rules\Enum;
use Spatie\LaravelData\Attributes\Validation\Rule;
use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The arguments `projects.create` takes. Every shipped locale starts
 * available. `copyFrom` names a project of the team, any client, whose `copy`
 * groups the new project starts with, copied once and not linked.
 */
#[TypeScript]
final class CreateProjectArgs extends Data
{
    /**
     * @param  array<int, string>  $domains
     * @param  array<int, string>  $copy  values of ProjectCopyGroup
     */
    public function __construct(
        #[Ulid]
        public string $clientId,
        #[Rule(new BoundedString(1, 128))]
        public string $name,
        public array $domains,
        public string $defaultLocale,
        #[Ulid]
        public ?string $copyFrom = null,
        #[LiteralTypeScriptType('App.Enums.ProjectCopyGroup[]')]
        public array $copy = [],
    ) {}

    /**
     * @return array<int, ProjectCopyGroup>
     */
    public function copyGroups(): array
    {
        return array_map(ProjectCopyGroup::from(...), $this->copy);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'domains' => ['present', 'array', 'max:50'],
            'domains.*' => ['string', 'distinct', new Domain],
            'defaultLocale' => ['required', 'string', new ShippedLocale],
            'copy' => ['array', 'required_with:copyFrom'],
            'copy.*' => ['distinct', new Enum(ProjectCopyGroup::class)],
        ];
    }
}
