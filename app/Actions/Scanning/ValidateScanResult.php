<?php

declare(strict_types=1);

namespace App\Actions\Scanning;

use App\Models\Scan;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Checks a posted or returned result against `$defs/ScanResult` (no extra
 * fields, so never a cookie value) and against the scan it answers: the same
 * job and driver, only the scan's pages and passes, each page and pass once.
 */
final readonly class ValidateScanResult
{
    /**
     * @return array{job: string, driver: string, startedAt: string, finishedAt: string, pages: array<int, array<string, mixed>>, errors: array<int, array{url: string|null, pass: string|null, message: string}>}
     *
     * @throws ValidationException
     */
    public function execute(Scan $scan, mixed $data): array
    {
        if (! is_array($data)) {
            throw ValidationException::withMessages(['result' => 'The result is not a JSON object.']);
        }

        $passes = Rule::in(Scan::PASSES);
        /** @var array{job: string, driver: string, startedAt: string, finishedAt: string, pages: array<int, array<string, mixed>>, errors: array<int, array{url: string|null, pass: string|null, message: string}>} $result */
        $result = Validator::make($data, [
            'job' => ['required', 'string', Rule::in([$scan->jobId()])],
            'driver' => ['required', 'string', Rule::in([$scan->driver->value])],
            'startedAt' => ['required', 'date'],
            'finishedAt' => ['required', 'date'],
            'pages' => ['present', 'array', 'max:'.(2 * max(1, count($scan->pages)))],
            'pages.*' => ['array:url,pass,cookies,storage,requests'],
            'pages.*.url' => ['required', 'string', Rule::in($scan->pages)],
            'pages.*.pass' => ['required', 'string', $passes],
            'pages.*.cookies' => ['present', 'array', 'max:1000'],
            'pages.*.cookies.*' => ['array:name,domain,path,lifetime,httpOnly,secure,sameSite'],
            'pages.*.cookies.*.name' => ['required', 'string', 'max:255'],
            'pages.*.cookies.*.domain' => ['required', 'string', 'max:255'],
            'pages.*.cookies.*.path' => ['required', 'string', 'max:1024'],
            'pages.*.cookies.*.lifetime' => ['present', 'nullable', 'integer', 'min:0'],
            'pages.*.cookies.*.httpOnly' => ['required', 'boolean:strict'],
            'pages.*.cookies.*.secure' => ['required', 'boolean:strict'],
            'pages.*.cookies.*.sameSite' => ['required', Rule::in(['Strict', 'Lax', 'None'])],
            'pages.*.storage' => ['present', 'array', 'max:1000'],
            'pages.*.storage.*' => ['array:type,key'],
            'pages.*.storage.*.type' => ['required', Rule::in(['local', 'session'])],
            'pages.*.storage.*.key' => ['required', 'string', 'max:255'],
            'pages.*.requests' => ['present', 'array', 'max:1000'],
            'pages.*.requests.*' => ['array:host,initiator'],
            'pages.*.requests.*.host' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9.-]+$/'],
            'pages.*.requests.*.initiator' => ['present', 'nullable', 'string', 'max:2048'],
            'errors' => ['present', 'array', 'max:'.(2 * max(1, count($scan->pages)))],
            'errors.*' => ['array:url,pass,message'],
            'errors.*.url' => ['present', 'nullable', 'string', 'max:2048'],
            'errors.*.pass' => ['present', 'nullable', $passes],
            'errors.*.message' => ['required', 'string', 'max:1000'],
        ])->validate();

        $loads = array_map(fn (array $page): string => "{$page['pass']} {$page['url']}", $result['pages']);
        if (count($loads) !== count(array_unique($loads))) {
            throw ValidationException::withMessages(['pages' => 'Each page and pass appears once.']);
        }

        return $result;
    }
}
