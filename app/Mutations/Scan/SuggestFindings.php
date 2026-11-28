<?php

declare(strict_types=1);

namespace App\Mutations\Scan;

use App\Ai\Actions\ClassifyScan;
use App\Data\ScanArgs;
use App\Data\ScanData;
use App\Models\Category;
use App\Models\Scan;
use App\Models\User;
use App\Rules\BoundedString;
use App\Services\Ai\Exceptions\AiException;
use App\Services\Ai\Runtime\AiRunner;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Asks the AI classifier (`scans.classify`) about the findings of a scan
 * that no service and no Open Cookie Database entry explains, and keeps each
 * answer on its finding as a suggestion with the source `ai`. Nothing is
 * applied: a person adds a service from it or leaves it.
 *
 * @extends Mutation<ScanArgs>
 */
#[ReactiveMutation('scans.suggest', result: ScanData::class)]
final class SuggestFindings extends Mutation
{
    public function __construct(private readonly AiRunner $ai) {}

    public static function args(): string
    {
        return ScanArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        app(ClassifyScan::class)->authorize($user, $args);
    }

    public function handle(Data $args): ScanData
    {
        $scan = Scan::query()->with('project')->findOrFail($args->scanId);
        $findings = ClassifyScan::unexplained($scan)->keyBy('id');

        if ($findings->isEmpty()) {
            throw ValidationException::withMessages(['scanId' => __('scans.nothing_to_suggest')]);
        }

        $user = Auth::user();
        assert($user instanceof User);
        try {
            $answer = $this->ai->generateJson('scans.classify', ['scanId' => $scan->id], $user);
        } catch (AiException $e) {
            throw ValidationException::withMessages(['scanId' => $e->getMessage()]);
        }

        // The model's answer is input like any other: only known ids, known
        // categories and bounded text are kept.
        $suggestions = Validator::make(is_array($answer) ? $answer : [], [
            'findings' => ['required', 'array'],
            'findings.*.id' => ['required', 'string', Rule::in($findings->keys()->all())],
            'findings.*.category' => ['required', Rule::in(Category::FIXED)],
            'findings.*.vendor' => ['required', new BoundedString(1, 128)],
            'findings.*.description' => ['required', new BoundedString(1, 500)],
        ])->validate()['findings'];

        foreach ($suggestions as $suggestion) {
            $findings[$suggestion['id']]->fill(['ai' => [
                'category' => $suggestion['category'],
                'vendor' => $suggestion['vendor'],
                'description' => $suggestion['description'],
            ]])->save();
        }

        return ScanData::fromModel($scan->load('requester'));
    }
}
