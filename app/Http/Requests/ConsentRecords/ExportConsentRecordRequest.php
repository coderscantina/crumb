<?php

declare(strict_types=1);

namespace App\Http\Requests\ConsentRecords;

use App\Enums\ConsentOutcome;
use App\Models\ConsentRecord;
use App\Support\Export\ExportFormat;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Which records to export: one project's or one client's, optionally for a range of days, an outcome and a region. */
final class ExportConsentRecordRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'format' => ['required', Rule::enum(ExportFormat::class)],
            'projectId' => ['nullable', 'ulid', 'required_without:clientId', 'prohibits:clientId'],
            'clientId' => ['nullable', 'ulid'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'outcome' => ['nullable', Rule::enum(ConsentOutcome::class)],
            'region' => ['nullable', 'regex:'.ConsentRecord::REGION_FILTER],
        ];
    }
}
