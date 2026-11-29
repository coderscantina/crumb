import type { RouteLocationRaw, RouteParamsRawGeneric } from 'vue-router'

import {
  projectSectionLabelKey,
  projectSectionRouteName,
  projectSections,
} from '~/lib/project-sections'
import { runtimeConfig } from '~/lib/runtime-config'

export type AppRouteName = string

export interface AccessEvaluationContext {
  me?: App.Data.MeData | null
  routeName?: AppRouteName | null
}

export interface AbilityRequirement {
  anyOf?: string[]
  allOf?: string[]
}

export interface RouteAccessRequirement {
  abilities?: string | AbilityRequirement
  check?: (context: AccessEvaluationContext) => boolean
}

export interface NavigationItem {
  labelKey: string
  /** A shorter label for the phone's tab bar, where `labelKey` would be cut off. The full label stays its accessible name. */
  shortLabelKey?: string
  /** A key of `navigationIcons`, or an Iconify name. */
  icon: string
  routeName: AppRouteName
  /** For a route below a record with params, such as a project's sections. */
  params?: RouteParamsRawGeneric
  /** Routes below this one that keep it marked as the current page. */
  activeRouteNames?: AppRouteName[]
}

export interface NavigationGroup {
  /** i18n key for the group heading, or `null` for an unlabelled group. */
  labelKey: string | null
  items: NavigationItem[]
}

/**
 * Iconify names for the `icon` keys above. Shared by the sidebar and the
 * command palette, so a new nav item is named once. `box` is what
 * make:feature gives a generated page; swap it for something that says what
 * the feature is.
 */
export const navigationIcons: Record<string, string> = {
  home: 'lucide:house',
  users: 'lucide:users',
  user: 'lucide:user',
  shield: 'lucide:shield',
  sparkles: 'lucide:sparkles',
  database: 'lucide:database',
  bell: 'lucide:bell',
  box: 'lucide:box',
  key: 'lucide:key-round',
  webhook: 'lucide:webhook',
  banner: 'lucide:panel-bottom',
  building: 'lucide:building-2',
  languages: 'lucide:languages',
  consent: 'lucide:file-check-2',
  scan: 'lucide:scan-search',
  settings: 'lucide:settings',
  team: 'lucide:briefcase-business',
  suspend: 'lucide:shield-off',
  palette: 'lucide:palette',
}

export const navigationIcon = (icon: string): string => navigationIcons[icon] ?? icon

/**
 * Sidebar order doubles as the access-denied fallback: the first item the
 * user may open is where a denial sends them.
 */
export const navigationItems: NavigationItem[] = [
  { labelKey: 'nav.dashboard', icon: 'home', routeName: 'dashboard' },
  { labelKey: 'nav.projects', icon: 'banner', routeName: 'projects' },
  { labelKey: 'nav.clients', icon: 'building', routeName: 'clients' },
  {
    labelKey: 'nav.consent',
    shortLabelKey: 'nav.short.consent',
    icon: 'consent',
    routeName: 'consent',
  },
  { labelKey: 'nav.assistant', icon: 'sparkles', routeName: 'assistant' },
  // kit:nav
]

/**
 * The pages about the signed-in person rather than the product. They are the
 * first group of the settings area and never sit in the team's navigation.
 */
export const accountNavigationItems: NavigationItem[] = [
  { labelKey: 'nav.profile', icon: 'user', routeName: 'account-profile' },
  { labelKey: 'nav.security', icon: 'shield', routeName: 'account-security' },
  {
    labelKey: 'nav.notifications',
    shortLabelKey: 'nav.short.notifications',
    icon: 'bell',
    routeName: 'account-notifications',
  },
  { labelKey: 'nav.data', icon: 'database', routeName: 'account-data' },
  { labelKey: 'nav.api', icon: 'key', routeName: 'account-api' },
]

/** The way into the settings area: pinned under the navigation, on every page. */
export const settingsNavigationItem: NavigationItem = {
  labelKey: 'nav.settings',
  icon: 'settings',
  routeName: 'settings',
}

/**
 * The settings area, in sidebar order: the person, the team, the
 * installation. Each item keeps its own ability, and a group nobody may open
 * anything in is dropped with its heading.
 */
export const settingsNavigation: NavigationGroup[] = [
  { labelKey: 'nav.sections.account', items: accountNavigationItems },
  {
    labelKey: 'nav.sections.team',
    items: [
      { labelKey: 'nav.team', icon: 'team', routeName: 'team-settings' },
      { labelKey: 'nav.users', icon: 'users', routeName: 'users' },
      { labelKey: 'nav.webhooks', icon: 'webhook', routeName: 'webhooks' },
      { labelKey: 'nav.branding', icon: 'palette', routeName: 'branding' },
    ],
  },
  {
    labelKey: 'nav.sections.installation',
    items: [
      {
        labelKey: 'nav.translations',
        icon: 'languages',
        routeName: 'translations',
        activeRouteNames: ['translation'],
      },
      { labelKey: 'nav.scanners', icon: 'scan', routeName: 'scanners' },
      { labelKey: 'nav.tcfSuspensions', icon: 'suspend', routeName: 'tcf-suspensions' },
    ],
  },
]

/** The item a team or settings page is listed under, for a page that sets no title of its own. */
export const findNavigationItem = (routeName: unknown): NavigationItem | null =>
  [...navigationItems, ...settingsNavigation.flatMap((group) => group.items)].find(
    (item) => item.routeName === routeName
  ) ?? null

/** A project's sections as navigation items, for the project whose id is given. */
export const projectNavigation = (projectId: string): NavigationGroup[] => {
  const groups: Array<NavigationGroup & { group: string | undefined }> = []

  for (const section of projectSections) {
    const item: NavigationItem = {
      labelKey: projectSectionLabelKey(section.name),
      icon: section.icon,
      routeName: projectSectionRouteName(section.name),
      params: { id: projectId },
    }
    const last = groups.at(-1)

    if (last && last.group === section.group) last.items.push(item)
    else
      groups.push({
        group: section.group,
        labelKey: section.group ? `projects.groups.${section.group}` : null,
        items: [item],
      })
  }

  return groups
}

/** Every section needs the project itself, then whatever it names on top. */
const projectSectionAccess = Object.fromEntries(
  projectSections.map((section): [AppRouteName, RouteAccessRequirement] => {
    const own =
      typeof section.abilities === 'string' ? { allOf: [section.abilities] } : section.abilities

    return [
      projectSectionRouteName(section.name),
      {
        abilities: own
          ? { ...own, allOf: ['projects.view', ...(own.allOf ?? [])] }
          : 'projects.view',
      },
    ]
  })
)

/** Route name → what it takes to open it. Drives the guard and the sidebar. */
export const routeAccessRequirements: Record<AppRouteName, RouteAccessRequirement> = {
  dashboard: { abilities: 'app.access' },
  users: { abilities: { anyOf: ['users.view', 'invites.view'] } },
  'account-profile': { abilities: 'app.access' },
  'account-security': { abilities: 'app.access' },
  'account-notifications': { abilities: 'app.access' },
  'account-data': { abilities: 'app.access' },
  'account-api': { abilities: 'app.access' },
  webhooks: { abilities: 'webhooks.manage' },
  branding: { abilities: 'branding.manage' },
  notifications: { abilities: 'app.access' },
  assistant: {
    // Two gates: the ability, and whether the installation has a provider
    // key at all. Without the second the item is a button that can only fail.
    abilities: 'ai.use',
    check: () => runtimeConfig.features.ai,
  },
  clients: { abilities: 'clients.view' },
  projects: { abilities: 'projects.view' },
  ...projectSectionAccess,
  settings: { abilities: 'app.access' },
  // Renaming the team is the owner's.
  'team-settings': { abilities: 'teams.manage' },
  // The shipped texts are the platform's: only is_root holds this.
  translations: { abilities: 'locales.manage' },
  translation: { abilities: 'locales.manage' },
  consent: { abilities: 'consent.view' },
  // A scanner worker serves every team: only is_root holds this.
  scanners: { abilities: 'scanners.manage' },
  // Suspending TCF acts across every team: only is_root holds this.
  'tcf-suspensions': { abilities: 'tcf.suspend' },
  // kit:access
}

export const getRouteAccessRequirement = (
  routeName?: AppRouteName | null
): RouteAccessRequirement | null =>
  routeName ? (routeAccessRequirements[routeName] ?? null) : null

export function hasAbilityRequirement(
  me: App.Data.MeData | null | undefined,
  requirement?: string | AbilityRequirement
): boolean {
  if (!requirement) return true
  if (me?.user.isRoot) return true

  const abilities = new Set(me?.abilities ?? [])

  if (typeof requirement === 'string') return abilities.has(requirement)

  const anyOf = requirement.anyOf ?? []
  const allOf = requirement.allOf ?? []

  if (anyOf.length > 0 && !anyOf.some((ability) => abilities.has(ability))) return false
  if (allOf.length > 0 && !allOf.every((ability) => abilities.has(ability))) return false

  return anyOf.length > 0 || allOf.length > 0
}

export function canAccessRequirement(
  requirement: RouteAccessRequirement | null | undefined,
  context: AccessEvaluationContext
): boolean {
  if (!requirement) return true
  if (context.me?.user.isRoot) return true
  if (requirement.abilities && !hasAbilityRequirement(context.me, requirement.abilities))
    return false
  if (requirement.check) return requirement.check(context)
  return true
}

export const canAccessRouteByName = (
  routeName: AppRouteName,
  context: AccessEvaluationContext
): boolean => canAccessRequirement(getRouteAccessRequirement(routeName), { ...context, routeName })

export const filterNavigationItems = (
  items: NavigationItem[],
  context: AccessEvaluationContext
): NavigationItem[] => items.filter((item) => canAccessRouteByName(item.routeName, context))

/** The groups with what the user may open in them; a group left empty is dropped. */
export const filterNavigationGroups = (
  groups: NavigationGroup[],
  context: AccessEvaluationContext
): NavigationGroup[] =>
  groups
    .map((group) => ({ ...group, items: filterNavigationItems(group.items, context) }))
    .filter((group) => group.items.length > 0)

export function firstAllowedRoute(context: AccessEvaluationContext): RouteLocationRaw | null {
  const item = navigationItems.find((entry) => canAccessRouteByName(entry.routeName, context))
  return item ? { name: item.routeName } : null
}
