# Locale sources

The shipped banner texts, one `<locale>.json` per locale. Publishing merges a project's overrides on top of these and writes one `$defs/LocaleFile` per locale ([consent model](../docs/contracts/consent-model.md#published-config)). Owned by Compliance ([0009](../docs/decisions/0009-locales-and-review.md)).

`de.json` and `en.json` are unreviewed drafts written in milestone 04 so publishing has a source. They are not legal copy. Milestone 08 replaces them with the reviewed texts, which change only with Mike's approval, and adds the other 22 locales.

## Format

| Key | Holds |
| --- | --- |
| `locale` | The locale code, the file's name |
| `reviewed` | Whether a lawyer reviewed this text. Copied into every published locale file, where the admin labels unreviewed texts |
| `status` | A note for people, never published |
| `banner` | Every key of `LocaleFile.banner`. `description` may contain `{privacyPolicy}` and `{imprint}`, `placeholder` contains `{service}` |
| `categories` | Name and description of the four fixed categories |
| `services` | A description per service catalogue key (`resources/catalog/services.json`) |

A locale is offered to projects once its file exists. Every file has the same keys; `tests/Feature/Publishing/LocaleSourcesTest.php` checks that.
