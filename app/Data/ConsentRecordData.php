<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\ConsentMode;
use App\Models\ConsentRecord;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One consent record as the admin shows it. `accepted` and `rejected` split
 * the choices into category keys, `services` are the ones accepted on their
 * own in a rejected category (0028); `ip` is the stored network, never an
 * address. `test` marks a test environment's record (0026). Load
 * `project.client` before mapping.
 */
#[TypeScript]
final class ConsentRecordData extends Data
{
    /**
     * @param  list<string>  $accepted
     * @param  list<string>  $rejected
     * @param  list<string>  $services
     */
    public function __construct(
        public string $id,
        public string $consentId,
        public string $projectId,
        public string $projectName,
        public string $projectKey,
        public string $clientName,
        public int $configVersion,
        public array $accepted,
        public array $rejected,
        public array $services,
        public ConsentMode $mode,
        public ?string $region,
        public bool $gpc,
        public ?string $tcString,
        public ?string $acString,
        public ?string $ip,
        public string $browser,
        public string $recordedAt,
        public ?string $variant,
        public bool $test,
    ) {}

    public static function fromModel(ConsentRecord $record): self
    {
        return new self(
            id: $record->id,
            consentId: $record->consent_id,
            projectId: $record->project_id,
            projectName: $record->project->name,
            projectKey: $record->project->key,
            clientName: $record->project->client->name,
            configVersion: $record->config_version,
            accepted: array_keys(array_filter($record->choices)),
            rejected: array_keys(array_filter($record->choices, fn (bool $accepted): bool => ! $accepted)),
            services: $record->services ?? [],
            mode: $record->mode,
            region: $record->region,
            gpc: $record->gpc,
            tcString: $record->tc_string,
            acString: $record->ac_string,
            ip: $record->ip,
            browser: $record->browser,
            recordedAt: $record->created_at->toIso8601String(),
            variant: $record->variant,
            test: $record->test,
        );
    }
}
