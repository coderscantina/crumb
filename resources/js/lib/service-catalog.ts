type Entry = App.Data.CatalogEntryData
type Finding = Pick<App.Data.FindingData, 'type' | 'name' | 'scope'>

/** What most sites carry, offered first while nothing is typed. */
export const POPULAR_SERVICES = [
  'google-analytics',
  'google-tag-manager',
  'meta-pixel',
  'youtube',
  'google-maps',
  'google-ads',
  'google-recaptcha',
  'hotjar',
] as const

/**
 * A catalogue entry as a project adds it. An entry for the site's own
 * cookies (a session, a language choice) names no vendor and no privacy
 * policy: those are the project's client and its privacy policy.
 */
export const entryForProject = (
  entry: Entry,
  project: Pick<App.Data.ProjectData, 'clientName' | 'privacyPolicyUrl'>
): Entry => ({
  ...entry,
  vendor: entry.vendor || project.clientName,
  privacyPolicyUrl: entry.privacyPolicyUrl || (project.privacyPolicyUrl ?? ''),
})

/** A cookie or storage name against a service's: exact, or a prefix ending in `*`. */
export const matchesName = (pattern: string, name: string): boolean =>
  pattern.endsWith('*') ? name.startsWith(pattern.slice(0, -1)) : name === pattern

/** A host against a service's: exact, or `*.` and a suffix. */
export const matchesHost = (pattern: string, host: string): boolean =>
  pattern.startsWith('*.') ? host.endsWith(pattern.slice(1)) : host === pattern

/**
 * The catalogue entry a scan finding belongs to, by the rules the banner
 * and the scan matching use (FindingMatcher on the server): a cookie by its
 * name or its domain, a storage key by type and name, a request by its host.
 */
export function catalogEntryFor(finding: Finding, catalog: Entry[]): Entry | null {
  const domain = finding.scope?.replace(/^\./, '') ?? null

  return (
    catalog.find((entry) => {
      if (finding.type === 'request')
        return entry.hosts.some((host) => matchesHost(host, finding.name))
      if (finding.type === 'storage')
        return entry.storage.some(
          (item) => item.type === finding.scope && matchesName(item.key, finding.name)
        )
      return (
        entry.cookies.some((cookie) => matchesName(cookie.name, finding.name)) ||
        (domain !== null && entry.hosts.some((host) => matchesHost(host, domain)))
      )
    }) ?? null
  )
}

/**
 * The entries a search term finds, best first: the name starts with it, the
 * name or vendor contains it, then a cookie or host starts with it, then
 * one contains it (so "_ga" or "doubleclick" finds its service). Without a term, the popular ones lead.
 */
export function searchCatalog(catalog: Entry[], term: string): Entry[] {
  const needle = term.trim().toLowerCase()

  if (needle === '') {
    const popular: readonly string[] = POPULAR_SERVICES
    const rank = (entry: Entry) => {
      const index = popular.indexOf(entry.key)
      return index === -1 ? popular.length : index
    }
    return [...catalog].sort((a, b) => rank(a) - rank(b))
  }

  const score = (entry: Entry): number => {
    const name = entry.name.toLowerCase()
    if (name.startsWith(needle)) return 0
    if (name.includes(needle) || entry.key.includes(needle)) return 1
    if (entry.vendor.toLowerCase().includes(needle)) return 2
    const inside = [...entry.cookies.map((cookie) => cookie.name), ...entry.hosts].map((value) =>
      value.toLowerCase()
    )
    // "_ga" finds the cookie _ga before __gads, which only contains it.
    if (inside.some((value) => value.startsWith(needle))) return 3
    return inside.some((value) => value.includes(needle)) ? 4 : -1
  }

  return catalog
    .map((entry) => ({ entry, score: score(entry) }))
    .filter((hit) => hit.score >= 0)
    .sort((a, b) => a.score - b.score)
    .map((hit) => hit.entry)
}

/** How long a cookie stays, in the largest unit that reads as a whole number. */
export function retentionParts(days: number | null): {
  unit: 'session' | 'days' | 'months' | 'years'
  count: number
} {
  if (days === null) return { unit: 'session', count: 0 }
  if (days >= 365 && days % 365 === 0) return { unit: 'years', count: days / 365 }
  if (days >= 60 && days % 30 === 0) return { unit: 'months', count: days / 30 }
  return { unit: 'days', count: days }
}
