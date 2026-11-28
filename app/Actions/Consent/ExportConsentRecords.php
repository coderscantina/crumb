<?php

declare(strict_types=1);

namespace App\Actions\Consent;

use App\Models\Client;
use App\Models\ConsentRecord;
use App\Models\Project;
use App\Support\Export\ExportFormat;
use App\Support\Export\ListExport;
use Dompdf\Dompdf;
use Dompdf\Options;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A client's or a project's consent records as a CSV or PDF file, oldest
 * first, optionally for a range of days (UTC): the proof a client hands
 * over. One row per stored record with exactly what was stored; the
 * project's name and key stand in for its id, as long as the project exists.
 */
final class ExportConsentRecords
{
    /**
     * The most records a PDF carries: about 60 MB of dompdf memory, inside a
     * shared host's 128 MB. A CSV carries ListExport::MAX_ROWS.
     */
    public const int PDF_ROWS = 1_000;

    public function execute(Project|Client $scope, ExportFormat $format, ?Carbon $from = null, ?Carbon $to = null): StreamedResponse
    {
        $projects = $scope instanceof Project
            ? collect([$scope])
            : Project::query()->where('client_id', $scope->id)->get(['id', 'name', 'key']);

        $query = $this->between(ConsentRecord::query()->whereIn('project_id', $projects->pluck('id')), $from, $to);

        $limit = $format === ExportFormat::Pdf ? self::PDF_ROWS : $format->rowLimit();
        // One record past the cap says the file stops early; counting all of
        // a large project's records would take seconds.
        $truncated = (clone $query)->orderBy('id')->skip($limit)->take(1)->value('id') !== null;
        $client = $scope instanceof Project ? $scope->client : $scope;
        $title = __('exports.consent.title', ['name' => $scope instanceof Project ? "{$client->name}, {$scope->name}" : $client->name])
            .($from || $to ? ' ('.($from?->toDateString() ?? '…').' – '.($to?->toDateString() ?? '…').')' : '');

        $basename = 'consent-records-'.($scope instanceof Project ? $scope->key : Str::slug($client->name));
        $columns = $this->columns();
        $rows = $this->rows($query->orderBy('id')->limit($limit), $projects->keyBy('id')->all());
        $headers = $truncated ? ['X-Export-Truncated' => '1'] : [];

        if ($format === ExportFormat::Csv) {
            return ListExport::stream($format, $basename, $title, array_values($columns), $rows, $headers);
        }

        return response()->streamDownload(function () use ($title, $columns, $rows): void {
            $options = new Options;
            $options->setIsRemoteEnabled(false);
            $options->setDefaultFont('DejaVu Sans');

            $dompdf = new Dompdf($options);
            $dompdf->setPaper('a4');
            $dompdf->loadHtml(View::make('exports.consent', [
                'title' => $title,
                'columns' => $columns,
                'rows' => iterator_to_array($rows, false),
                'printedAt' => now()->toDayDateTimeString(),
            ])->render());
            $dompdf->render();

            echo $dompdf->output();
        }, $basename.'-'.now()->format('Y-m-d').'.pdf', [
            'Content-Type' => $format->contentType(),
            'X-Export-Row-Limit' => (string) $limit,
            ...$headers,
        ]);
    }

    /**
     * Every record of a team as the admin's CSV, with no row limit: the
     * operator's export (`consent:export`). It covers records of deleted
     * projects and of a deleted team, which no admin page reaches; their
     * project column holds the project id.
     */
    public function writeTeamCsv(string $teamId, string $target, ?Carbon $from = null, ?Carbon $to = null): void
    {
        $query = $this->between(ConsentRecord::query()->withoutTeamScope()->where('team_id', $teamId), $from, $to);
        $projects = Project::query()->withoutTeamScope()->where('team_id', $teamId)->get(['id', 'name', 'key'])->keyBy('id')->all();

        ListExport::writeCsv(array_values($this->columns()), $this->rows($query->orderBy('id'), $projects), $target);
    }

    /**
     * @param  Builder<ConsentRecord>  $query
     * @return Builder<ConsentRecord>
     */
    private function between(Builder $query, ?Carbon $from, ?Carbon $to): Builder
    {
        return $query
            ->when($from, fn (Builder $query, Carbon $from) => $query->where('created_at', '>=', $from->copy()->startOfDay()))
            ->when($to, fn (Builder $query, Carbon $to) => $query->where('created_at', '<', $to->copy()->addDay()->startOfDay()));
    }

    /** @return array<string, string> */
    private function columns(): array
    {
        /** @var array<string, string> $columns */
        $columns = (array) __('exports.consent.columns');

        return $columns;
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
            $project = $projects[$record->project_id] ?? null;

            yield [
                $record->created_at->utc()->format('Y-m-d H:i:s'),
                $record->consent_id,
                $project === null ? $record->project_id : "{$project->name} ({$project->key})",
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
