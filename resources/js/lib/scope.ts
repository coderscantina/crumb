/** A project as the scope selector and the command palette list it. */
export type ScopeProject = Pick<
  App.Data.ProjectSummaryData,
  'id' | 'name' | 'domains' | 'clientId' | 'clientName'
>

/** A client with the projects the signed-in person may open. */
export interface ScopeClient {
  id: string
  name: string
  projects: ScopeProject[]
}

const byName = (a: { name: string }, b: { name: string }): number =>
  a.name.localeCompare(b.name, undefined, { sensitivity: 'base' })

/**
 * Clients by name with their projects under them. `clients` may be missing
 * (a client's person cannot list them), so a project always brings its own
 * client along; a client without projects only shows when it is listed.
 */
export function buildScopeTree(
  clients: ReadonlyArray<{ id: string; name: string }>,
  projects: ReadonlyArray<ScopeProject>
): ScopeClient[] {
  const tree = new Map<string, ScopeClient>()

  for (const client of clients)
    tree.set(client.id, { id: client.id, name: client.name, projects: [] })

  for (const project of projects) {
    const client = tree.get(project.clientId) ?? {
      id: project.clientId,
      name: project.clientName,
      projects: [],
    }
    client.projects.push(project)
    tree.set(client.id, client)
  }

  return [...tree.values()]
    .map((client) => ({ ...client, projects: [...client.projects].sort(byName) }))
    .sort(byName)
}

const normalize = (value: string): string => value.trim().toLocaleLowerCase()

/** A client in a filtered tree. `matched` is false when it is only there to say whose the projects are. */
export type ScopeMatch = ScopeClient & { matched: boolean }

/**
 * The part of the tree a search term keeps. A client that matches keeps all
 * its projects; a project that matches by name or domain keeps its client
 * above it, so a hit is never shown without where it belongs.
 */
export function filterScopeTree(tree: ScopeClient[], term: string): ScopeMatch[] {
  const needle = normalize(term)
  const matches = (value: string) => normalize(value).includes(needle)

  return tree.flatMap<ScopeMatch>((client) => {
    if (needle === '' || matches(client.name)) return [{ ...client, matched: true }]

    const projects = client.projects.filter(
      (project) => matches(project.name) || project.domains.some(matches)
    )

    return projects.length > 0 ? [{ ...client, projects, matched: false }] : []
  })
}

/**
 * The first clients of a tree, as many as fit in `rows` list rows (a client
 * and each of its projects take one), and how many clients that leaves out.
 * The selector and the palette draw this instead of every row a large team
 * has: search reaches the rest, and a list of a thousand rows opens slowly.
 */
export function capScopeTree<T extends ScopeClient>(
  tree: T[],
  rows: number
): { clients: T[]; hidden: number } {
  const clients: T[] = []
  let used = 0

  for (const client of tree) {
    const size = 1 + client.projects.length
    // The first client always shows, however many projects it has.
    if (clients.length > 0 && used + size > rows) break
    clients.push(client)
    used += size
  }

  return { clients, hidden: tree.length - clients.length }
}

/** The projects a search term finds by name, client or domain, the first `limit` of them. */
export function findScopeProjects(
  projects: ReadonlyArray<ScopeProject>,
  term: string,
  limit: number
): ScopeProject[] {
  const needle = normalize(term)
  if (needle === '') return projects.slice(0, limit)

  const found: ScopeProject[] = []
  for (const project of projects) {
    if (
      normalize(project.name).includes(needle) ||
      normalize(project.clientName).includes(needle) ||
      project.domains.some((domain) => normalize(domain).includes(needle))
    ) {
      found.push(project)
      if (found.length === limit) break
    }
  }
  return found
}
