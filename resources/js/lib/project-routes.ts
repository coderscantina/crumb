import type { RouteLocationRaw } from 'vue-router'

/** The parts of a project a link can open. */
export type ProjectSection =
  | 'overview'
  | 'services'
  | 'scans'
  | 'texts'
  | 'theme'
  | 'policy'
  | 'tcf'
  | 'consent'
  | 'settings'

/**
 * Where a part of a project lives. The one place that knows, so the
 * dashboard's links follow when the project page changes shape.
 */
export const projectRoute = (
  projectId: string,
  section: ProjectSection = 'overview'
): RouteLocationRaw => ({
  name: 'project',
  params: { id: projectId },
  query: section === 'overview' ? {} : { tab: section },
})
