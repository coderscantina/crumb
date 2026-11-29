import type { RouteLocationRaw } from 'vue-router'

import { projectSectionRouteName } from '~/lib/project-sections'

/** The parts of a project a link can open. */
export type ProjectSection =
  | 'overview'
  | 'services'
  | 'scripts'
  | 'scans'
  | 'texts'
  | 'theme'
  | 'policy'
  | 'tcf'
  | 'experiment'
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
  name: projectSectionRouteName(section),
  params: { id: projectId },
})
