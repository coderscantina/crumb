<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * How a project is scanned. Each start URL must be on one of the project's
 * domains; the mutation checks that against the project.
 */
#[TypeScript]
final class UpdateScanSettingsArgs extends Data
{
    /**
     * @param  array<int, string>  $startUrls
     */
    public function __construct(
        #[Ulid]
        public string $projectId,
        public array $startUrls,
        public bool $weekly,
    ) {}

    /**
     * @return array<string, array<int, string>>
     */
    public static function rules(): array
    {
        return [
            // Empty is allowed: it means each domain's home page.
            'startUrls' => ['present', 'array', 'max:20'],
            'startUrls.*' => ['required', 'string', 'max:2048', 'url:http,https', 'distinct']];
    }
}
