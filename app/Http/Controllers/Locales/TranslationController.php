<?php

declare(strict_types=1);

namespace App\Http\Controllers\Locales;

use App\Actions\Locales\CheckTranslation;
use App\Actions\Locales\DraftLocale;
use App\Data\TranslationData;
use App\Data\TranslationSummaryData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Locales\CheckTranslationRequest;
use App\Models\User;
use App\Services\Auth\AuthorizationService;
use App\Support\LocaleSources;
use App\Support\Translations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The translation editor (/translations). REST rather than reactive: the
 * texts live in locales/*.json, which no table change invalidates. The
 * shipped texts belong to the platform, not to a team, so every call needs
 * `locales.manage`, which only is_root holds; writes also need an
 * installation that writes its locale files (crumb.locales_editable).
 */
final class TranslationController extends Controller
{
    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly Translations $translations,
    ) {}

    /** GET /api/translations: where each of the 24 locales stands. */
    public function index(Request $request, LocaleSources $sources): JsonResponse
    {
        $this->allow($request);

        return response()->json(array_map(TranslationSummaryData::of(...), $sources->locales()));
    }

    /** GET /api/translations/{locale}: every text of one translation. */
    public function show(Request $request, string $locale): JsonResponse
    {
        $this->allow($request, $locale);

        return response()->json(TranslationData::of($locale));
    }

    /** PUT /api/translations/{locale}: texts a person checked. */
    public function update(CheckTranslationRequest $request, string $locale, CheckTranslation $action): JsonResponse
    {
        $this->allow($request, $locale, write: true);

        $action->execute($locale, $request->texts());

        return response()->json(TranslationData::of($locale));
    }

    /** POST /api/translations/{locale}/draft: AI drafts for every stale text. */
    public function draft(Request $request, string $locale, DraftLocale $action): JsonResponse
    {
        $user = $this->allow($request, $locale, write: true);

        $drafted = $action->execute($user, $locale);

        return response()->json(['drafted' => count($drafted), 'translation' => TranslationData::of($locale)]);
    }

    private function allow(Request $request, ?string $locale = null, bool $write = false): User
    {
        $user = $request->user();

        abort_unless($user instanceof User && $this->authorization->can($user, 'locales.manage'), 403);
        abort_if($locale !== null && ! $this->translations->isTranslation($locale), 404);
        abort_if($write && ! config('crumb.locales_editable'), 403, __('translations.readOnly'));

        return $user;
    }
}
