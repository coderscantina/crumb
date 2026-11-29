# Locale sources

The shipped banner texts, one `<locale>.json` per official EU language plus Norwegian (`no`), Turkish (`tr`) and Ukrainian (`uk`). Publishing merges a project's overrides on top of these and writes one `$defs/LocaleFile` per locale ([consent model](../docs/contracts/consent-model.md#published-config)). Owned by Compliance ([0009](../docs/decisions/0009-locales-and-review.md)).

## Sources and translations

`de.json` and `en.json` are the source. They say the same thing, are reviewed by a lawyer, and change only with Mike's approval. Until the review happens they carry `"reviewed": false`.

The other 25 are translations of the source. Each translated text records the source revision it was made from and who stands behind it:

| State | Means |
| --- | --- |
| `ai-draft` | Drafted by a model from the DE and EN text. No person has checked it |
| `checked` | A person checked it against the source in the translation editor |

The source revision of a text is the first 12 hex digits of `sha256(<de text> + "\0" + <en text>)`. When the DE or the EN text changes, the recorded revision no longer matches and every translation of that text is stale until it is drafted or checked again. Nothing stores the stale flag; `App\Support\Translations` computes it. No translation is legally reviewed, so all 25 keep `"reviewed": false`.

## Format

| Key | Holds |
| --- | --- |
| `locale` | The locale code, the file's name |
| `reviewed` | Whether a lawyer reviewed this text. Copied into every published locale file, where the admin labels unreviewed texts |
| `status` | A note for people, never published |
| `banner` | Every key of `LocaleFile.banner`, the labels of the cookie information included (`cookieName` to `consentChange`). `description` contains `{privacyPolicy}` and may contain `{imprint}`, `placeholder` contains `{service}` once |
| `categories` | Name and description of the four fixed categories |
| `services` | A description per service catalogue key (`resources/catalog/services.json`) |
| `review` | Translations only: per text path (`banner.title`, `categories.analytics.name`, `services.youtube.description`) its `state` and the source `revision` it was made from |

A locale is offered to projects once its file exists.

## TCF labels

`tcf/<locale>.json` holds crumb's own labels around the TCF texts: the first layer intro, the group headings, the switch labels and the vendor facts (`$defs/TcfTexts.labels`). Purpose, special purpose, feature, special feature and data category names and descriptions are not here: they are the GVL's, in IAB Europe's translation (`purposes-<lang>.json`, fetched by `php artisan tcf:sync`) and English where IAB has none. IAB names the files by ISO 639-1 code like crumb does, `purposes-no.json`, `purposes-tr.json` and `purposes-uk.json` included; only `pt` reads `purposes-pt-pt.json`. `tcf/de.json` and `tcf/en.json` are the source; the other 25 carry the same `reviewed`, `status` and `review` keys as the banner translations, with paths like `labels.intro` and the revision hashed from the DE and EN label.

## Changing texts

- A source text: edit `de.json` and `en.json` by hand, with Mike's approval. `php artisan locales:check` then lists the translations that went stale.
- A translation: the translation editor in the admin (`/translations`, root only). "Draft stale texts" asks the AI action `translations.draft` for every stale text and stores the drafts as `ai-draft`; saving a text there marks it `checked`. The editor writes these files, so it only writes where `CRUMB_LOCALES_EDITABLE` is true (the default with `APP_ENV=local`): check translations on a local install and commit the files.

## Checks

`php artisan locales:check` runs in `bin/gate` and as a PHPUnit test. It checks the banner texts and the TCF labels the same way and fails unless all 27 locales exist in both, every one has every text of its `en.json` with the same placeholders, and every translated text has a review entry. Stale texts are listed but pass.
