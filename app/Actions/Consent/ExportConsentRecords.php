<?php

declare(strict_types=1);

namespace App\Actions\Consent;

use App\Models\Client;
use App\Models\ConsentRecord;
use App\Models\Project;
use App\Support\Export\ExportFormat;
use App\Support\Export\ListExport;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A client's or a project's consent records as a CSV or PDF file, oldest
 * first, optionally for a range of days (UTC): the proof a client hands
 * over. One row per stored record with exactly what was stored; the
 * project's name and key stand in for its id.
 */
final class ExportConsentRecords
{
    public function execute(Project|Client $scope, ExportFormat $format, ?Carbon $from = null, ?Carbon $to = null): StreamedResponse
    {
        $projects = $scope instanceof Project
            ? collect([$scope])
            : Project::query()->where('client_id', $scope->id)->get(['id', 'name', 'key']);

        $query = ConsentRecord::query()
            ->whereIn('project_id', $projects->pluck('id'))
            ->when($from, fn (Builder $query, Carbon $from) => $query->where('created_at', '>=', $from->copy()->startOfDay()))
            ->when($to, fn (Builder $query, Carbon $to) => $query->where('created_at', '<', $to->copy()->addDay()->startOfDay()));

        $total = (clone $query)->count();
        $client = $scope instanceof Project ? $scope->client : $scope;
        $title = __('exports.consent.title', ['name' => $scope instanceof Project ? "{$client->name}, {$scope->name}" : $client->name])
            .($from || $to ? ' ('.($from?->toDateString() ?? '…').' – '.($to?->toDateString() ?? '…').')' : '');

        return ListExport::stream(
            format: $format,
            basename: 'consent-records-'.($scope instanceof Project ? $scope->key : Str::slug($client->name)),
            title: $title,
            headings: array_values(array_map(strval(...), (array) __('exports.consent.columns'))),
            rows: $this->rows($query->orderBy('id')->limit($format->rowLimit()), $projects->keyBy('id')->all()),
            headers: $total > $format->rowLimit() ? ['X-Export-Truncated' => '1'] : [],
        );
    }

    /**
     * One record per row, in the column order `exports.consent.columns` names.
     *
     * @param  Builder<ConsentRecord>  $query
     * @param  array<string, Project>  $projects
     * @return Generator<int, list<string|int>>
     */
    private function rows(Builder $query, array $projects): Generator
    {
        $yes = (string) __('exports.consent.yes');
        $no = (string) __('exports.consent.no');

        foreach ($query->cursor() as $record) {
            $project = $projects[$record->project_id];

            yield [
                $record->created_at->utc()->format('Y-m-d H:i:s'),
                $record->consent_id,
                "{$project->name} ({$project->key})",
                $record->config_version,
                $record->mode->value,
                $record->region ?? '',
                $record->gpc ? $yes : $no,
                implode(' ', array_keys(array_filter($record->choices))),
                implode(' ', array_keys(array_filter($record->choices, fn (bool $accepted): bool => ! $accepted))),
                $record->tc_string ?? '',
                $record->ip ?? '',
                $record->browser,
            ];
        }
    }
}
