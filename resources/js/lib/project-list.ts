import type { TableSort } from '~/composables/useTableQueryState'
import { optInRate } from '~/lib/consent-stats'

/**
 * The projects list: one row per project, put together from the three
 * queries the dashboard already asks (`projects.list`, `projects.attention`,
 * `projects.consent`), then narrowed and ordered in the browser. A team's
 * projects fit in one answer, so search and sort need no round trip.
 */

/** Where the banner stands, the worst first. */
export type ProjectState = 'approval' | 'draft' | 'changed' | 'live'

/** What the last scan says. `none` is a project that is not live yet. */
export type ScanHealth = 'violations' | 'failed' | 'missing' | 'stale' | 'clean' | 'none'

/** The list's coarse cut, as the segments above it offer it. */
export const PROJECT_SEGMENTS = ['all', 'attention', 'approval', 'draft'] as const
export type ProjectSegment = (typeof PROJECT_SEGMENTS)[number]

export interface ProjectRow {
  id: string
  name: string
  clientId: string
  clientName: string
  domains: string[]
  liveVersion: number | null
  state: ProjectState
  scan: ScanHealth
  /** Violations of the last scan, when that is what it found. */
  violations: number
  /** Domains the install check did not find the banner on. */
  missingDomains: number
  /** Languages whose texts nobody has checked yet. */
  uncheckedLocales: number
  /** Every reason the project needs someone, most urgent first. */
  issues: App.Data.AttentionIssueData[]
  /** Choices in the period, and null while the statistics have not arrived. */
  records: number | null
  optIn: number | null
  trend: number[] | null
}

const SCAN_ISSUES: Partial<Record<App.Enums.AttentionType, ScanHealth>> = {
  violations: 'violations',
  'scan-failed': 'failed',
  'scan-missing': 'missing',
  'scan-stale': 'stale',
}

export function buildProjectRows(
  projects: ReadonlyArray<App.Data.ProjectSummaryData>,
  attention: ReadonlyArray<App.Data.ProjectAttentionData> | undefined,
  consent: ReadonlyArray<App.Data.ProjectConsentData> | undefined
): ProjectRow[] {
  const issuesOf = new Map(attention?.map((entry) => [entry.projectId, entry.issues]))
  const consentOf = new Map(consent?.map((entry) => [entry.projectId, entry]))

  return projects.map((project) => {
    const issues = issuesOf.get(project.id) ?? []
    const has = (type: App.Enums.AttentionType) => issues.find((issue) => issue.type === type)
    const stats = consentOf.get(project.id)
    const scanIssue = issues.find((issue) => SCAN_ISSUES[issue.type])

    return {
      id: project.id,
      name: project.name,
      clientId: project.clientId,
      clientName: project.clientName,
      domains: project.domains,
      liveVersion: project.liveVersion,
      state: project.awaitingApproval
        ? 'approval'
        : project.liveVersion === null
          ? 'draft'
          : has('unpublished')
            ? 'changed'
            : 'live',
      scan: scanIssue
        ? (SCAN_ISSUES[scanIssue.type] ?? 'none')
        : project.liveVersion === null
          ? 'none'
          : 'clean',
      violations: has('violations')?.count ?? 0,
      missingDomains: has('install')?.count ?? 0,
      uncheckedLocales: has('texts')?.count ?? 0,
      issues,
      // A project without a row in the answer had no choices in the period.
      records: consent ? (stats?.records ?? 0) : null,
      optIn: stats ? optInRate(stats) : null,
      trend: stats?.trend ?? null,
    }
  })
}

const inSegment: Record<ProjectSegment, (row: ProjectRow) => boolean> = {
  all: () => true,
  attention: (row) => row.issues.length > 0,
  approval: (row) => row.state === 'approval',
  draft: (row) => row.state === 'draft',
}

export const countProjectSegments = (rows: ProjectRow[]): Record<ProjectSegment, number> => ({
  all: rows.length,
  attention: rows.filter(inSegment.attention).length,
  approval: rows.filter(inSegment.approval).length,
  draft: rows.filter(inSegment.draft).length,
})

export interface ProjectListFilter {
  segment: ProjectSegment
  search: string
  clientId: string | null
  scan: ScanHealth | null
}

export function filterProjectRows(rows: ProjectRow[], filter: ProjectListFilter): ProjectRow[] {
  const needle = filter.search.trim().toLocaleLowerCase()
  const matches = (value: string) => value.toLocaleLowerCase().includes(needle)

  return rows.filter(
    (row) =>
      inSegment[filter.segment](row) &&
      (filter.clientId === null || row.clientId === filter.clientId) &&
      (filter.scan === null || row.scan === filter.scan) &&
      (needle === '' ||
        matches(row.name) ||
        matches(row.clientName) ||
        row.domains.some((domain) => matches(domain)))
  )
}

const STATE_RANK: Record<ProjectState, number> = { approval: 0, draft: 1, changed: 2, live: 3 }
const SCAN_RANK: Record<ScanHealth, number> = {
  violations: 0,
  failed: 1,
  missing: 2,
  stale: 3,
  clean: 4,
  none: 5,
}

const text = (a: string, b: string): number =>
  a.localeCompare(b, undefined, { sensitivity: 'base' })

/** A project without a figure sorts last in either direction: it has nothing to compare. */
const figure =
  (pick: (row: ProjectRow) => number | null) =>
  (a: ProjectRow, b: ProjectRow, sign: number): number => {
    const left = pick(a)
    const right = pick(b)
    if (left === null || right === null) return left === right ? 0 : left === null ? 1 : -1
    return (left - right) * sign
  }

const COMPARE: Record<string, (a: ProjectRow, b: ProjectRow, sign: number) => number> = {
  name: (a, b, sign) => text(a.name, b.name) * sign,
  client: (a, b, sign) => text(a.clientName, b.clientName) * sign,
  state: (a, b, sign) => (STATE_RANK[a.state] - STATE_RANK[b.state]) * sign,
  scan: (a, b, sign) =>
    (SCAN_RANK[a.scan] - SCAN_RANK[b.scan] || b.violations - a.violations) * sign,
  records: figure((row) => row.records),
  optIn: figure((row) => row.optIn),
}

/** The columns the list sorts by. Anything else in the URL falls back to the name. */
export const PROJECT_SORT_COLUMNS = Object.keys(COMPARE)

export function sortProjectRows(rows: ProjectRow[], sort: TableSort): ProjectRow[] {
  const compare = COMPARE[sort.column] ?? COMPARE.name
  const sign = sort.direction === 'desc' ? -1 : 1

  return rows.toSorted((a, b) => compare?.(a, b, sign) || text(a.name, b.name) || text(a.id, b.id))
}
