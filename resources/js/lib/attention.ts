import type { ProjectSection } from '~/lib/project-routes'

/**
 * Why a project needs someone: where each reason is dealt with, its icon and
 * how loud it is. Red breaks the banner, amber waits on someone, the rest is
 * housekeeping. The dashboard and the projects list both read this.
 */
export const ATTENTION_REASONS: Record<
  App.Enums.AttentionType,
  { section: ProjectSection; icon: string; tone: string }
> = {
  violations: { section: 'scans', icon: 'lucide:shield-alert', tone: 'text-destructive' },
  install: { section: 'overview', icon: 'lucide:unplug', tone: 'text-destructive' },
  'scan-failed': { section: 'scans', icon: 'lucide:circle-x', tone: 'text-destructive' },
  approval: { section: 'overview', icon: 'lucide:hourglass', tone: 'text-warning' },
  unpublished: { section: 'overview', icon: 'lucide:upload', tone: 'text-warning' },
  draft: { section: 'overview', icon: 'lucide:file-pen-line', tone: 'text-warning' },
  'scan-missing': { section: 'scans', icon: 'lucide:scan-search', tone: 'text-muted' },
  'scan-stale': { section: 'scans', icon: 'lucide:history', tone: 'text-muted' },
  texts: { section: 'texts', icon: 'lucide:languages', tone: 'text-muted' },
}
