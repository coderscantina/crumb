import type { RouteLocationRaw } from 'vue-router'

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
  icon: string
  routeName: AppRouteName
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
}

/**
 * Sidebar order doubles as the access-denied fallback: the first item the
 * user may open is where a denial sends them.
 */
export const navigationItems: NavigationItem[] = [
  { labelKey: 'nav.dashboard', icon: 'home', routeName: 'dashboard' },
  { labelKey: 'nav.projects', icon: 'banner', routeName: 'projects' },
  { labelKey: 'nav.clients', icon: 'building', routeName: 'clients' },
  { labelKey: 'nav.consent', icon: 'consent', routeName: 'consent' },
  { labelKey: 'nav.users', icon: 'users', routeName: 'users' },
  { labelKey: 'nav.assistant', icon: 'sparkles', routeName: 'assistant' },
  { labelKey: 'nav.webhooks', icon: 'webhook', routeName: 'webhooks' },
  { labelKey: 'nav.translations', icon: 'languages', routeName: 'translations' },
  { labelKey: 'nav.scanners', icon: 'scan', routeName: 'scanners' },
  // kit:nav
]

/**
 * The pages about the signed-in person rather than the product. They are not
 * in the sidebar on purpose: they hang off the account menu and off the
 * settings sub-nav, and they never compete with a feature for the eye.
 */
export const accountNavigationItems: NavigationItem[] = [
  { labelKey: 'nav.profile', icon: 'user', routeName: 'account-profile' },
  { labelKey: 'nav.security', icon: 'shield', routeName: 'account-security' },
  { labelKey: 'nav.notifications', icon: 'bell', routeName: 'account-notifications' },
  { labelKey: 'nav.data', icon: 'database', routeName: 'account-data' },
  { labelKey: 'nav.api', icon: 'key', routeName: 'account-api' },
]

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
  notifications: { abilities: 'app.access' },
  assistant: {
    // Two gates: the ability, and whether the installation has a provider
    // key at all. Without the second the item is a button that can only fail.
    abilities: 'ai.use',
    check: () => runtimeConfig.features.ai,
  },
  clients: { abilities: 'clients.view' },
  projects: { abilities: 'projects.view' },
  project: { abilities: 'projects.view' },
  // The shipped texts are the platform's: only is_root holds this.
  translations: { abilities: 'locales.manage' },
  translation: { abilities: 'locales.manage' },
  consent: { abilities: 'consent.view' },
  // A scanner worker serves every team: only is_root holds this.
  scanners: { abilities: 'scanners.manage' },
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

export function firstAllowedRoute(context: AccessEvaluationContext): RouteLocationRaw | null {
  const item = navigationItems.find((entry) => canAccessRouteByName(entry.routeName, context))
  return item ? { name: item.routeName } : null
}
