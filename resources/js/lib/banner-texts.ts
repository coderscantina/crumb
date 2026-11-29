import type { LocaleFile } from '../../../packages/runtime/src/contract'

/** The links a banner text may hold, as `{privacyPolicy}` and `{imprint}`. */
export const TEXT_LINKS = ['privacyPolicy', 'imprint'] as const
export type TextLink = (typeof TEXT_LINKS)[number]

/** Splits a text into plain parts and the link placeholders in it, in order. */
export const splitLinks = (text: string): Array<{ text: string } | { link: TextLink }> =>
  text
    .split(/(\{(?:privacyPolicy|imprint)\})/)
    .filter((part) => part !== '')
    .map((part) => {
      const link = TEXT_LINKS.find((name) => part === `{${name}}`)
      return link ? { link } : { text: part }
    })

/**
 * A locale file with texts from the editor on top, keyed by the paths the
 * texts editor stores (`banner.title`, `categories.<key>.name`,
 * `services.<key>.description`). Paths for a category or service the file
 * does not have are left out. The file itself is not changed.
 */
export const withTexts = (file: LocaleFile, texts: Record<string, string>): LocaleFile => {
  const banner = { ...file.banner }
  const categories = { ...file.categories }
  const services = { ...file.services }

  for (const [path, text] of Object.entries(texts)) {
    const [area, key, field] = path.split('.')
    if (!key) continue
    if (area === 'banner') banner[key as keyof LocaleFile['banner']] = text
    const category = categories[key]
    if (area === 'categories' && category && (field === 'name' || field === 'description'))
      categories[key] = { ...category, [field]: text }
    const service = services[key]
    if (area === 'services' && service && field === 'description')
      services[key] = { ...service, description: text }
  }

  return { ...file, banner, categories, services }
}
