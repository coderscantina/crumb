import { computed, ref } from 'vue'
import { useRoute, type RouteLocationNormalized, type RouteLocationRaw } from 'vue-router'

import { useAuth } from '~/composables/useAuth'
import {
  filterNavigationGroups,
  filterNavigationItems,
  firstAllowedRoute,
  navigationItems,
  projectNavigation,
  settingsNavigation,
  type NavigationGroup,
  type NavigationItem,
} from '~/lib/access-control'
import { appConfig } from '~/lib/app-config'

export type NavigationSection = NavigationGroup

/** Where the shell is: the team's pages, one project, or the settings area. */
export type NavigationArea = 'app' | 'project' | 'settings'

export interface NavigationBack {
  labelKey: string
  to: RouteLocationRaw
}

/** The last page outside the settings area, so leaving settings returns there. */
const lastAppPath = ref<string | null>(null)

/** Pages that say "you cannot be here" are no place to come back to. */
const DEAD_ENDS = new Set<unknown>(['access-denied', 'not-found'])

/** Called by the router after every navigation. */
export const rememberAppRoute = (to: RouteLocationNormalized): void => {
  if (to.meta.layout !== 'app' || to.meta.area === 'settings' || DEAD_ENDS.has(to.name)) return
  lastAppPath.value = to.fullPath
}

/** Whether `item` is the page the route shows, or a parent of it. */
export const isNavigationItemActive = (
  item: NavigationItem,
  routeName: RouteLocationNormalized['name']
): boolean =>
  item.routeName === routeName ||
  (typeof routeName === 'string' && (item.activeRouteNames?.includes(routeName) ?? false))

/**
 * The team's own pages, grouped the way `appConfig.sidebar.sections` asks
 * for.
 *
 * Grouping is by route name, not by copying the items, so an item added at
 * `// kit:nav` in `access-control.ts` appears on its own: unlisted names land
 * in `overflowSection`. Empty groups are dropped, which is what keeps a
 * heading from hanging over nothing when access filtering removes its items.
 */
const groupAppItems = (items: NavigationItem[]): NavigationSection[] => {
  const config = appConfig.sidebar.sections
  if (config.length === 0) return items.length > 0 ? [{ labelKey: null, items }] : []

  const buckets = config.map<NavigationSection>((section) => ({
    labelKey: section.labelKey ?? null,
    items: [],
  }))

  const overflow = Math.min(Math.max(appConfig.sidebar.overflowSection, 0), buckets.length - 1)
  const placement = new Map<string, number>()

  config.forEach((section, index) => {
    for (const routeName of section.items) placement.set(routeName, index)
  })

  // Config order inside a section, declaration order for what the config
  // never mentions: a generated feature lands at the end, not at random.
  const ordered = [...items].sort((a, b) => {
    const sectionA = placement.get(a.routeName) ?? overflow
    const sectionB = placement.get(b.routeName) ?? overflow
    if (sectionA !== sectionB) return sectionA - sectionB

    const rankA = config[sectionA]?.items.indexOf(a.routeName) ?? -1
    const rankB = config[sectionB]?.items.indexOf(b.routeName) ?? -1
    if (rankA === rankB) return 0
    if (rankA === -1) return 1
    if (rankB === -1) return -1
    return rankA - rankB
  })

  for (const item of ordered) {
    const bucket = buckets[placement.get(item.routeName) ?? overflow]
    bucket?.items.push(item)
  }

  return buckets.filter((section) => section.items.length > 0)
}

/**
 * The navigation of the place the user is in, filtered to what they may open.
 * The route decides the place: a project's sections while one is open, the
 * settings pages inside settings, the team's pages everywhere else. `back` is
 * the way out of a place, and is null on the team's own pages.
 */
export function useNavigation() {
  const auth = useAuth()
  const route = useRoute()

  const context = computed(() => ({ me: auth.me.value }))
  const area = computed<NavigationArea>(() => route.meta.area ?? 'app')

  const sections = computed<NavigationSection[]>(() => {
    if (!auth.me.value) return []

    if (area.value === 'project') {
      return filterNavigationGroups(projectNavigation(String(route.params.id)), context.value)
    }
    if (area.value === 'settings') return filterNavigationGroups(settingsNavigation, context.value)

    return groupAppItems(filterNavigationItems(navigationItems, context.value))
  })

  const items = computed(() => sections.value.flatMap((section) => section.items))

  const back = computed<NavigationBack | null>(() => {
    if (area.value === 'project') return { labelKey: 'nav.projects', to: { name: 'projects' } }
    if (area.value === 'settings') {
      return {
        labelKey: 'nav.backToApp',
        to: lastAppPath.value ?? firstAllowedRoute(context.value) ?? { name: 'dashboard' },
      }
    }
    return null
  })

  return { area, back, items, sections }
}
