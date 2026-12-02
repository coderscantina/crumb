<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\ClientRights;
use App\Enums\ConsentMode;
use App\Enums\GoogleConsentMode;
use App\Models\Project;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One project as its editor reads it. Flat, so each tab's form binds the
 * fields it edits: settings, policy, theme and texts. `pointerUrl` is what
 * the embed snippet loads. `isTemplate` says new projects of the team start
 * from it. `environments` are production and its test environments, the
 * same list on each of them (0026); `parentId` and `environment` are set on
 * a test environment. Load ProjectData::WITH before mapping.
 */
#[TypeScript]
final class ProjectData extends Data
{
    /** What fromModel() reads besides the row. */
    public const array WITH = ['team', 'client', 'livePublication', 'pendingPublication.requester', 'installCheck', 'environments', 'parent.environments'];

    /**
     * @param  array<int, string>  $domains
     * @param  array<int, string>  $locales
     * @param  array<int, RegionModeData>  $policyRegions
     * @param  array<string, array<string, string>>  $texts
     * @param  array<int, EnvironmentData>  $environments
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
        public ?string $cookieDomain,
        public ConsentMode $policyDefault,
        #[DataCollectionOf(RegionModeData::class)]
        public array $policyRegions,
        public int $reaskAfterRejectDays,
        public ?int $reaskAfterAcceptDays,
        public GoogleConsentMode $consentMode,
        public ?string $groupUrl,
        public string $layout,
        public string $position,
        public ThemeTokensData $tokens,
        public string $css,
        #[LiteralTypeScriptType("'bottom-left' | 'bottom-right' | 'edge-left' | 'edge-right' | 'link' | null")]
        public ?string $settingsButton,
        /** @var array{int, int}|null */
        #[LiteralTypeScriptType('[number, number] | null')]
        public ?array $settingsButtonMargin,
        #[LiteralTypeScriptType("'crumb' | 'cookie' | null")]
        public ?string $settingsButtonIcon,
        public bool $languageSwitcher,
        public bool $serviceSwitches,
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
        public ?string $parentId,
        public ?string $environment,
        #[DataCollectionOf(EnvironmentData::class)]
        public array $environments,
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
            cookieDomain: $project->cookie_domain,
            policyDefault: $project->policy_default,
            policyRegions: $regions,
            reaskAfterRejectDays: $project->reask_after_reject_days,
            reaskAfterAcceptDays: $project->reask_after_accept_days,
            consentMode: $project->consent_mode,
            groupUrl: $project->group_url,
            layout: $project->theme['layout'],
            position: $project->theme['position'],
            tokens: ThemeTokensData::from($project->theme['tokens'] ?? []),
            css: $project->theme['css'],
            settingsButton: $project->theme['settingsButton'] ?? null,
            settingsButtonMargin: $project->theme['settingsButtonMargin'] ?? null,
            settingsButtonIcon: $project->theme['settingsButtonIcon'] ?? null,
            languageSwitcher: $project->theme['languageSwitcher'] ?? false,
            serviceSwitches: $project->theme['serviceSwitches'] ?? true,
            texts: $project->texts,
            version: $project->currentVersion(),
            liveVersion: $live?->config_version,
            scopeVersion: $live?->scope_version,
            publishedAt: $live?->published_at?->toIso8601String(),
            pending: $project->pendingPublication ? PublicationData::fromModel($project->pendingPublication) : null,
            installCheck: $project->installCheck ? InstallCheckData::fromModel($project->installCheck) : null,
            pointerUrl: Project::publishUrl()."/p_{$project->key}.js",
            isTemplate: $project->team->template_project_id === $project->id,
            parentId: $project->parent_id,
            environment: $project->environment,
            environments: self::environments($project),
        );
    }

    /**
     * Production first, then its test environments by name.
     *
     * @return array<int, EnvironmentData>
     */
    private static function environments(Project $project): array
    {
        $production = $project->parent ?? $project;

        return [EnvironmentData::fromModel($production), ...$production->environments->map(EnvironmentData::fromModel(...))->all()];
    }
}
