<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\ProjectSection;
use Illuminate\Validation\Rule;
use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The arguments `projects.copySettings` takes: copy these sections of `sourceId` onto `id`. */
#[TypeScript]
final class CopySettingsProjectArgs extends Data
{
    /**
     * @param  array<int, string>  $sections  ProjectSection values
     */
    public function __construct(
        #[Ulid]
        public string $id,
        #[Ulid]
        public string $sourceId,
        #[LiteralTypeScriptType('App.Enums.ProjectSection[]')]
        public array $sections,
    ) {}

    /**
     * @return array<int, ProjectSection>
     */
    public function sections(): array
    {
        return array_map(ProjectSection::from(...), $this->sections);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'sourceId' => ['different:id'],
            'sections' => ['required', 'array', 'min:1'],
            'sections.*' => ['distinct', Rule::enum(ProjectSection::class)],
        ];
    }
}
