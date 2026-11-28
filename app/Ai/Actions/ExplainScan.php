<?php

declare(strict_types=1);

namespace App\Ai\Actions;

use App\Actions\Scanning\FindingMatcher;
use App\Data\FindingData;
use App\Data\ScanArgs;
use App\Models\Scan;
use App\Services\Ai\AiAction;
use App\Services\Ai\Attributes\AiStream;
use App\Services\Ai\Support\Prompt;
use Illuminate\Contracts\Auth\Authenticatable;
use Spatie\LaravelData\Data;

/**
 * Explains a scan's findings in plain language for the agency's client
 * (decision 0012): what was set before consent and why that matters, what
 * runs after consent and who it belongs to. Streamed to whoever may see the
 * project, clients included. Never stored.
 *
 * @extends AiAction<ScanArgs>
 */
#[AiStream('scans.explain')]
final class ExplainScan extends AiAction
{
    public static function args(): string
    {
        return ScanArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('view', Scan::query()->findOrFail($args->scanId)->project);
    }

    public function system(Data $args): string
    {
        return implode("\n", [
            'You explain the results of a cookie scan to the owner of a website, who is not technical.',
            'A violation is something the site stored or loaded before the visitor agreed, which EU law only allows for things the site needs to work.',
            'Start with the violations, if any: what each one is, who runs it, and what the agency should do about it. Then summarise what runs after consent, grouped by vendor.',
            'Plain, short sentences. No legal advice, no scare words, no markdown tables. Three short paragraphs at most.',
            'Answer in the language the request names.',
        ]);
    }

    public function prompt(Data $args): Prompt
    {
        $scan = Scan::query()->with(['project', 'findings'])->findOrFail($args->scanId);
        $matcher = FindingMatcher::for($scan->project);

        return Prompt::make('Explain the scan below. Write in '.(app()->getLocale() === 'de' ? 'German' : 'English').'.')
            ->with('site', ['name' => $scan->project->name, 'domains' => $scan->project->domains, 'pagesScanned' => count($scan->pages)])
            ->with('findings', $scan->findings->map(function ($finding) use ($matcher): array {
                $data = FindingData::fromModel($finding, $matcher);

                return [
                    'type' => $data->type->value,
                    'name' => $data->name,
                    'setBeforeConsent' => $data->beforeConsent,
                    'violation' => $data->violation,
                    'service' => $data->serviceName,
                    'category' => $data->category,
                    'vendor' => $data->vendor,
                    'about' => $data->description,
                    'source' => $data->source?->value,
                ];
            })->values()->all());
    }

    /**
     * @return array<string, mixed>
     */
    public function options(Data $args): array
    {
        return ['temperature' => 0.4];
    }
}
