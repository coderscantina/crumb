import type { Component } from 'vue'

import type { AbilityRequirement } from '~/lib/access-control'

/**
 * The sections of a project, in sidebar order. This list is the one place a
 * section is declared: the router builds `/projects/:id/<name>` from it, the
 * sidebar and the phone drawer list it while a project is open, and the
 * command palette offers it.
 *
 * To add a section, add one entry here and its label at
 * `projects.sections.<name>` in the locale files. The component receives the
 * loaded project as its `project` prop.
 */
export interface ProjectSection {
  /** URL segment, route name suffix (`project-<name>`) and label key suffix. */
  name: string
  /** Iconify name. */
  icon: string
  /** Sidebar group. Neighbours with the same group share one heading (`projects.groups.<group>`). */
  group?: ProjectSectionGroup
  /** Needed on top of `projects.view`, which every section requires. */
  abilities?: string | AbilityRequirement
  component: () => Promise<{ default: Component }>
}

export type ProjectSectionGroup = 'banner' | 'monitor'

/** The section at `/projects/:id` itself. Its route keeps the name `project`. */
export const PROJECT_INDEX_SECTION = 'overview'

export const projectSections: ProjectSection[] = [
  {
    name: PROJECT_INDEX_SECTION,
    icon: 'lucide:layout-dashboard',
    component: () => import('~/pages/projects/sections/Overview.vue'),
  },
  {
    name: 'services',
    icon: 'lucide:blocks',
    group: 'banner',
    component: () => import('~/components/projects/ServicesEditor.vue'),
  },
  {
    name: 'scripts',
    icon: 'lucide:file-code-2',
    group: 'banner',
    component: () => import('~/components/projects/ManagedScriptsEditor.vue'),
  },
  {
    name: 'texts',
    icon: 'lucide:type',
    group: 'banner',
    component: () => import('~/components/projects/TextsEditor.vue'),
  },
  {
    name: 'theme',
    icon: 'lucide:palette',
    group: 'banner',
    component: () => import('~/components/projects/ThemeEditor.vue'),
  },
  {
    name: 'policy',
    icon: 'lucide:scale',
    group: 'banner',
    component: () => import('~/components/projects/PolicyEditor.vue'),
  },
  {
    name: 'tcf',
    icon: 'lucide:megaphone',
    group: 'banner',
    component: () => import('~/components/projects/TcfEditor.vue'),
  },
  {
    name: 'experiment',
    icon: 'lucide:split',
    group: 'banner',
    component: () => import('~/components/projects/ExperimentEditor.vue'),
  },
  {
    name: 'scans',
    icon: 'lucide:scan-search',
    group: 'monitor',
    component: () => import('~/components/scans/ScansPanel.vue'),
  },
  {
    name: 'consent',
    icon: 'lucide:file-check-2',
    group: 'monitor',
    abilities: 'consent.view',
    component: () => import('~/pages/projects/Stats.vue'),
  },
  {
    name: 'settings',
    icon: 'lucide:settings-2',
    component: () => import('~/components/projects/ProjectSettings.vue'),
  },
]

export const projectSectionRouteName = (name: string): string =>
  name === PROJECT_INDEX_SECTION ? 'project' : `project-${name}`

export const projectSectionLabelKey = (name: string): string => `projects.sections.${name}`

/** The section a project route name belongs to, or null outside a project. */
export const projectSectionOfRoute = (routeName: unknown): ProjectSection | null =>
  projectSections.find((section) => projectSectionRouteName(section.name) === routeName) ?? null
