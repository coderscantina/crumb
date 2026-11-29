<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\ProjectCopyGroup;
use Illuminate\Validation\Rules\Enum;
use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The arguments `projects.copySettings` takes: replace these groups of `id` with `sourceId`'s. */
#[TypeScript]
final class CopySettingsProjectArgs extends Data
{
    /**
     * @param  array<int, string>  $groups  values of ProjectCopyGroup
     */
    public function __construct(
        #[Ulid]
        public string $id,
        #[Ulid]
        public string $sourceId,
        #[LiteralTypeScriptType('App.Enums.ProjectCopyGroup[]')]
        public array $groups,
    ) {}

    /**
     * @return array<int, ProjectCopyGroup>
     */
    public function copyGroups(): array
    {
        return array_map(ProjectCopyGroup::from(...), $this->groups);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'sourceId' => ['different:id'],
            'groups' => ['required', 'array', 'min:1'],
            'groups.*' => ['distinct', new Enum(ProjectCopyGroup::class)],
        ];
    }
}
