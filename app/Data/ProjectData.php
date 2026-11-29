<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\ClientRights;
use App\Enums\ConsentMode;
use App\Models\Project;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One project as its editor reads it. Flat, so each tab's form binds the
 * fields it edits: settings, policy, theme and texts. `pointerUrl` is what
 * the embed snippet loads. `isTemplate` says new projects of the team start
 * from it. Load `team`, `client`, `livePublication`,
 * `pendingPublication.requester` and `installCheck` before mapping.
 */
#[TypeScript]
final class ProjectData extends Data
{
    /** What fromModel() reads besides the row. */
    public const array WITH = ['team', 'client', 'livePublication', 'pendingPublication.requester', 'installCheck'];

    /**
     * @param  array<int, string>  $domains
     * @param  array<int, string>  $locales
     * @param  array<int, RegionModeData>  $policyRegions
     * @param  array<string, array<string, string>>  $texts
     */
    public function __construct(
        public string $id,
        public string $key,
        public string $name,
        public string $clientId,
        public string $clientName,
        public ClientRights $clientRights,
        public array $domains,
        public string $defaultLocale,
        public array $locales,
        public ?string $privacyPolicyUrl,
        public ?string $imprintUrl,
        public ConsentMode $policyDefault,
        #[DataCollectionOf(RegionModeData::class)]
        public array $policyRegions,
        public int $reaskAfterRejectDays,
        public int $consentLifetimeDays,
        public ?string $cookieDomain,
        public bool $linkHandoff,
        public string $layout,
        public string $position,
        public ThemeTokensData $tokens,
        public string $css,
        public ?string $floatingButton,
        #[LiteralTypeScriptType('Record<string, Record<string, string>>')]
        public array $texts,
        public int $version,
        public ?int $liveVersion,
        public ?int $scopeVersion,
        public ?string $publishedAt,
        public ?PublicationData $pending,
        public ?InstallCheckData $installCheck,
        public string $pointerUrl,
        public bool $isTemplate,
    ) {}

    public static function fromModel(Project $project): self
    {
        $live = $project->livePublication;
        $regions = [];
        // MySQL's JSON type keeps no key order; the editor lists them sorted.
        $overrides = $project->policy_regions;
        ksort($overrides);

        foreach ($overrides as $region => $mode) {
            $regions[] = new RegionModeData((string) $region, ConsentMode::from($mode));
        }

        return new self(
            id: $project->id,
            key: $project->key,
            name: $project->name,
            clientId: $project->client_id,
            clientName: $project->client->name,
            clientRights: $project->client->rights,
            domains: $project->domains,
            defaultLocale: $project->default_locale,
            locales: $project->locales,
            privacyPolicyUrl: $project->privacy_policy_url,
            imprintUrl: $project->imprint_url,
            policyDefault: $project->policy_default,
            policyRegions: $regions,
            reaskAfterRejectDays: $project->reask_after_reject_days,
            consentLifetimeDays: $project->consent_lifetime_days,
            cookieDomain: $project->cookie_domain,
            linkHandoff: $project->link_handoff,
            layout: $project->theme['layout'],
            position: $project->theme['position'],
            tokens: ThemeTokensData::from($project->theme['tokens'] ?? []),
            css: $project->theme['css'],
            floatingButton: $project->theme['floatingButton'] ?? null,
            texts: $project->texts,
            version: $project->currentVersion(),
            liveVersion: $live?->config_version,
            scopeVersion: $live?->scope_version,
            publishedAt: $live?->published_at?->toIso8601String(),
            pending: $project->pendingPublication ? PublicationData::fromModel($project->pendingPublication) : null,
            installCheck: $project->installCheck ? InstallCheckData::fromModel($project->installCheck) : null,
            pointerUrl: Project::publishUrl()."/p_{$project->key}.js",
            isTemplate: $project->team->template_project_id === $project->id,
        );
    }
}
