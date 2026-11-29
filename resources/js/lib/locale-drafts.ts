type DraftService = Pick<App.Data.ServiceData, 'key' | 'catalogKey'>

/**
 * The texts a project would ship in one language as an AI draft nobody
 * checked: the source's drafted paths the project uses and does not
 * override. A drafted catalogue description counts once per service built
 * from that entry, under the service's own path (`services.<key>.description`).
 */
export function shippedDrafts(
  source: App.Data.LocaleSourceData | undefined,
  overrides: Readonly<Record<string, string>>,
  services: readonly DraftService[]
): string[] {
  if (!source) return []

  return source.drafts.flatMap((path) => {
    const [group, catalogKey] = path.split('.')
    const paths =
      group === 'services'
        ? services
            .filter((service) => service.catalogKey === catalogKey)
            .map((service) => `services.${service.key}.description`)
        : [path]
    return paths.filter((own) => !overrides[own])
  })
}
