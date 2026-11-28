<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The arguments `projects.updateTexts` takes: every override of one locale,
 * by text path (`banner.title`, `categories.analytics.name`,
 * `services.ga4.description`). A path left out or empty uses the shipped
 * text again.
 */
#[TypeScript]
final class UpdateProjectTextsArgs extends Data
{
    /**
     * @param  array<string, string|null>  $texts
     */
    public function __construct(
        #[Ulid]
        public string $id,
        public int $version,
        public string $locale,
        #[LiteralTypeScriptType('Record<string, string | null>')]
        public array $texts,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'texts' => ['present', 'array', 'max:500'],
            'texts.*' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
