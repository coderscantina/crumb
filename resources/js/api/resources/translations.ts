import { BaseResource } from '~/api/resources/base-resource'

export interface DraftResult {
  drafted: number
  translation: App.Data.TranslationData
}

/**
 * The shipped translations of the banner texts (locales/README.md). Only
 * is_root may call these; writes need an installation that writes its
 * locale files.
 */
export class TranslationsResource extends BaseResource {
  protected basePath = '/api/translations'

  index(): Promise<App.Data.TranslationSummaryData[]> {
    return this.client.get(this.basePath)
  }

  show(locale: string): Promise<App.Data.TranslationData> {
    return this.client.get(this.idPath(locale))
  }

  /** Stores texts a person checked against the current source. */
  check(locale: string, texts: Record<string, string>): Promise<App.Data.TranslationData> {
    return this.client.put(this.idPath(locale), { texts })
  }

  /** Asks the AI action for a draft of every stale text. */
  draft(locale: string): Promise<DraftResult> {
    return this.client.post(this.idPath(locale, '/draft'))
  }
}
