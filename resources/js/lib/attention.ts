import type { ProjectSection } from '~/lib/project-routes'

/**
 * Why a project needs someone: where each reason is dealt with, its icon and
 * how loud it is. Red breaks the banner, amber waits on someone, the rest is
 * housekeeping. The dashboard and the projects list both read this.
 *
 * `client` marks what a client's person is shown: a publish waiting for
 * them and the problems visitors of their sites meet. The rest is the
 * agency's own work.
 */
export const ATTENTION_REASONS: Record<
  App.Enums.AttentionType,
  { section: ProjectSection; icon: string; tone: string; client?: true }
> = {
  violations: {
    section: 'scans',
    icon: 'lucide:shield-alert',
    tone: 'text-destructive',
    client: true,
  },
  install: { section: 'overview', icon: 'lucide:unplug', tone: 'text-destructive', client: true },
  'scan-failed': { section: 'scans', icon: 'lucide:circle-x', tone: 'text-destructive' },
  approval: { section: 'overview', icon: 'lucide:hourglass', tone: 'text-warning', client: true },
  unpublished: { section: 'overview', icon: 'lucide:upload', tone: 'text-warning' },
  draft: { section: 'overview', icon: 'lucide:file-pen-line', tone: 'text-warning' },
  'scan-missing': { section: 'scans', icon: 'lucide:scan-search', tone: 'text-muted' },
  'scan-stale': { section: 'scans', icon: 'lucide:history', tone: 'text-muted' },
  texts: { section: 'texts', icon: 'lucide:languages', tone: 'text-muted' },
}

const RANK = Object.keys(ATTENTION_REASONS)

/**
 * The attention list as a client's person sees it: only the reasons marked
 * `client`, projects left without one dropped, the most urgent first.
 */
export const clientAttention = (
  projects: readonly App.Data.ProjectAttentionData[]
): App.Data.ProjectAttentionData[] =>
  projects
    .map((project) => ({
      ...project,
      issues: project.issues.filter((issue) => ATTENTION_REASONS[issue.type].client),
    }))
    .filter((project) => project.issues.length > 0)
    .toSorted(
      (a, b) => RANK.indexOf(a.issues[0]?.type ?? '') - RANK.indexOf(b.issues[0]?.type ?? '')
    )
