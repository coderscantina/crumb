<?php

declare(strict_types=1);

namespace App\Ai\Actions;

use App\Actions\Scanning\FindingMatcher;
use App\Data\ScanArgs;
use App\Models\Scan;
use App\Models\ScanFinding;
use App\Services\Ai\AiAction;
use App\Services\Ai\Attributes\AiStream;
use App\Services\Ai\Support\Prompt;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Data;

/**
 * Suggests a category, vendor and description for the findings of a scan
 * that neither a service nor the Open Cookie Database explains (decision
 * 0012). Answers JSON; `scans.suggest` stores it as a suggestion, which a
 * person turns into a service or ignores. Never applied on its own.
 *
 * @extends AiAction<ScanArgs>
 */
#[AiStream('scans.classify')]
final class ClassifyScan extends AiAction
{
    public static function args(): string
    {
        return ScanArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->allow($user, 'ai.use');
        $this->gate($user)->authorize('update', Scan::query()->findOrFail($args->scanId)->project);
    }

    public function system(Data $args): string
    {
        return implode("\n", [
            'You classify cookies, browser storage keys and third-party hosts that a cookie scanner found on a website.',
            'For each finding, name the most likely vendor, a consent category and one plain sentence on what it does.',
            'Categories: necessary (the site cannot work without it), functional (preferences, embedded features), analytics (measuring use), marketing (advertising, tracking across sites).',
            'When unsure, choose the stricter category and say so in the description. Never invent a vendor; use "Unknown" instead.',
            'Answer with JSON only: {"findings": [{"id": "<finding id>", "category": "...", "vendor": "...", "description": "..."}]}.',
        ]);
    }

    public function prompt(Data $args): Prompt
    {
        $findings = self::unexplained(Scan::query()->findOrFail($args->scanId));

        return Prompt::make('Classify every finding below. Use the ids as given.')
            ->with('findings', $findings->map(fn (ScanFinding $finding): array => [
                'id' => $finding->id,
                'type' => $finding->type->value,
                'name' => $finding->name,
                'scope' => $finding->scope,
                'setBeforeConsent' => $finding->before_consent,
                'loadedBy' => $finding->details['initiators'] ?? [],
            ])->values()->all());
    }

    /**
     * @return array<string, mixed>
     */
    public function options(Data $args): array
    {
        return ['json' => true, 'temperature' => 0.1];
    }

    /**
     * Findings no service and no Open Cookie Database entry explains.
     *
     * @return Collection<int, ScanFinding>
     */
    public static function unexplained(Scan $scan): Collection
    {
        $matcher = FindingMatcher::for($scan->project);

        return $scan->findings()->whereNull('ocd')->orderBy('id')->limit(100)->get()
            ->filter(fn (ScanFinding $finding): bool => $matcher->service($finding) === null)
            ->values();
    }
}
