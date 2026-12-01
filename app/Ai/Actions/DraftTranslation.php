<?php

declare(strict_types=1);

namespace App\Ai\Actions;

use App\Data\DraftTranslationArgs;
use App\Services\Ai\AiAction;
use App\Services\Ai\Attributes\AiStream;
use App\Services\Ai\Support\Prompt;
use App\Support\Translations;
use Illuminate\Contracts\Auth\Authenticatable;
use Spatie\LaravelData\Data;

/**
 * Drafts banner texts in one of the 25 translated languages from the DE and
 * EN source (decision 0012). The answer is a JSON object by text path;
 * App\Actions\Locales\DraftLocale checks it and stores each text as an
 * `ai-draft` with the source revision it was made from. A person checks it
 * in the translation editor before anyone calls it checked.
 *
 * @extends AiAction<DraftTranslationArgs>
 */
#[AiStream('translations.draft')]
final class DraftTranslation extends AiAction
{
    /** English names of the target languages, for the instruction. */
    public const array LANGUAGES = [
        'bg' => 'Bulgarian', 'cs' => 'Czech', 'da' => 'Danish', 'el' => 'Greek', 'es' => 'Spanish (Spain)',
        'et' => 'Estonian', 'fi' => 'Finnish', 'fr' => 'French (France)', 'ga' => 'Irish', 'hr' => 'Croatian',
        'hu' => 'Hungarian', 'it' => 'Italian', 'lt' => 'Lithuanian', 'lv' => 'Latvian', 'mt' => 'Maltese',
        'nl' => 'Dutch', 'no' => 'Norwegian (Bokmål)', 'pl' => 'Polish', 'pt' => 'Portuguese (Portugal)', 'ro' => 'Romanian', 'sk' => 'Slovak',
        'sl' => 'Slovenian', 'sv' => 'Swedish', 'tr' => 'Turkish', 'uk' => 'Ukrainian',
    ];

    public function __construct(private readonly Translations $translations) {}

    public static function args(): string
    {
        return DraftTranslationArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->allow($user, 'locales.manage');
    }

    public function system(Data $args): string
    {
        return implode("\n", [
            'You translate the texts of a cookie consent banner that websites in the European Union show their visitors.',
            'Each text comes in German and English. Both are the same legally reviewed text; translate their meaning, not one of them word for word.',
            'Rules:',
            '- Keep the meaning exact. Add nothing, leave nothing out, do not soften or strengthen what consent covers.',
            '- Plain, neutral words a visitor understands at once. Use the polite form of address where the language has one and websites use it.',
            '- "Accept all" and "Reject all" are equally neutral and about as long. No persuasion, no exclamation marks.',
            '- Keep every placeholder in curly braces, such as {privacyPolicy} or {service}, exactly as written and as often as in the source.',
            '- Keep product and company names (Google Analytics, YouTube, Facebook) as they are.',
            '- banner.serviceCount holds plural forms as <category>:<text>, joined by |. Write one form for each CLDR plural category the target language uses for whole numbers (zero, one, two, few, many, other), each with {count}, and always other.',
            '- Use the terms the GDPR and the ePrivacy Directive use in the official text of the target language, for example for consent and cookies.',
            'Answer with one JSON object that maps each path of the request to its translation, and nothing else.',
        ]);
    }

    public function prompt(Data $args): Prompt
    {
        $de = $this->translations->texts('de');
        $en = $this->translations->texts('en');

        // The language name is ours, from the validated locale; the texts are fenced.
        return Prompt::make('Translate the texts below into '.self::LANGUAGES[$args->locale]." ({$args->locale}).")
            ->with('texts', collect($args->paths)->mapWithKeys(fn (string $path): array => [
                $path => ['de' => $de[$path] ?? '', 'en' => $en[$path] ?? ''],
            ])->all());
    }

    /**
     * @return array<string, mixed>
     */
    public function options(Data $args): array
    {
        return ['json' => true, 'temperature' => 0.2, 'max_tokens' => 8000];
    }
}
