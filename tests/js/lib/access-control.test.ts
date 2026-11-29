import { describe, expect, it } from 'vitest'

import {
  accountNavigationItems,
  canAccessRouteByName,
  filterNavigationGroups,
  filterNavigationItems,
  firstAllowedRoute,
  hasAbilityRequirement,
  navigationItems,
  settingsNavigation,
} from '~/lib/access-control'
import { runtimeConfig } from '~/lib/runtime-config'

const me = (abilities: string[], isRoot = false): App.Data.MeData => ({
  user: {
    id: 'u',
    name: 'Mike',
    email: 'm@example.test',
    locale: 'en',
    avatarUrl: null,
    pendingEmail: null,
    role: 'member',
    isRoot,
    emailVerified: true,
    twoFactorEnabled: false,
    lastLoginAt: null,
    createdAt: '',
  },
  abilities,
  team: { id: 'team', name: 'Team' },
  teams: [{ id: 'team', name: 'Team' }],
  brand: runtimeConfig.brand,
  client: null,
  dpaRequired: false,
  upgrade: null,
})

describe('hasAbilityRequirement', () => {
  it('handles string, anyOf and allOf requirements', () => {
    const context = me(['app.access', 'users.view'])

    expect(hasAbilityRequirement(context, 'app.access')).toBe(true)
    expect(hasAbilityRequirement(context, 'users.manage')).toBe(false)
    expect(hasAbilityRequirement(context, { anyOf: ['users.manage', 'users.view'] })).toBe(true)
    expect(hasAbilityRequirement(context, { allOf: ['users.manage', 'users.view'] })).toBe(false)
    expect(hasAbilityRequirement(context, {})).toBe(false)
    expect(hasAbilityRequirement(null, 'app.access')).toBe(false)
  })

  it('root short-circuits everything', () => {
    expect(hasAbilityRequirement(me([], true), 'anything')).toBe(true)
  })
})

describe('navigation', () => {
  it('hides pages the user cannot open and picks the first allowed one as fallback', () => {
    const context = { me: me(['app.access']) }

    expect(filterNavigationItems(navigationItems, context).map((item) => item.routeName)).toEqual([
      'dashboard',
    ])
    expect(
      filterNavigationItems(accountNavigationItems, context).map((item) => item.routeName)
    ).toEqual([
      'account-profile',
      'account-security',
      'account-notifications',
      'account-data',
      'account-api',
    ])
    expect(canAccessRouteByName('users', context)).toBe(false)
    expect(
      filterNavigationGroups(settingsNavigation, context).map((group) => group.labelKey)
    ).toEqual(['nav.sections.account'])
    expect(firstAllowedRoute(context)).toEqual({ name: 'dashboard' })
    expect(firstAllowedRoute({ me: me([]) })).toBeNull()
  })

  it('opens a project section with the project ability plus its own', () => {
    expect(canAccessRouteByName('project-services', { me: me(['projects.view']) })).toBe(true)
    expect(canAccessRouteByName('project-services', { me: me(['consent.view']) })).toBe(false)
    expect(canAccessRouteByName('project-consent', { me: me(['projects.view']) })).toBe(false)
    expect(
      canAccessRouteByName('project-consent', { me: me(['projects.view', 'consent.view']) })
    ).toBe(true)
  })

  it('routes without a requirement are open', () => {
    expect(canAccessRouteByName('login', { me: null })).toBe(true)
  })
})
