import { afterEach, describe, expect, it } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { useAuth } from '~/composables/useAuth'
import { rememberAppRoute, useNavigation } from '~/composables/useNavigation'
import { navigationItems } from '~/lib/access-control'
import { runtimeConfig } from '~/lib/runtime-config'
import { projectSections } from '~/lib/project-sections'

import { withSetup, type Harness } from '../support/harness'

const person = (abilities: string[], isRoot = false): App.Data.MeData => ({
  user: {
    id: 'u',
    name: 'Mike',
    email: 'm@example.test',
    locale: 'en',
    role: 'owner',
    isRoot,
    emailVerified: true,
    twoFactorEnabled: false,
    lastLoginAt: null,
    createdAt: '',
    avatarUrl: null,
    pendingEmail: null,
  },
  abilities,
  team: { id: 'team', name: 'Team' },
  teams: [{ id: 'team', name: 'Team' }],
  client: null,
  dpaRequired: false,
  upgrade: null,
  brand: runtimeConfig.brand,
})

const root = person([], true)

const signIn = (me: App.Data.MeData | null) => {
  const auth = useAuth()
  auth.me.value = me
  auth.ready.value = true
}

const stub = { template: '<div />' }

const router = createRouter({
  history: createMemoryHistory(),
  routes: [
    { path: '/', name: 'dashboard', component: stub, meta: { layout: 'app' } },
    { path: '/projects', name: 'projects', component: stub, meta: { layout: 'app' } },
    {
      path: '/projects/:id/:section?',
      name: 'project',
      component: stub,
      meta: { layout: 'app', area: 'project' },
    },
    {
      path: '/settings/profile',
      name: 'account-profile',
      component: stub,
      meta: { layout: 'app', area: 'settings' },
    },
  ],
})

const at = async (path: string): Promise<Harness<ReturnType<typeof useNavigation>>> => {
  await router.push(path)
  await router.isReady()
  rememberAppRoute(router.currentRoute.value)

  return withSetup(useNavigation, { plugins: [router] })
}

afterEach(() => {
  signIn(null)
})

describe('useNavigation', () => {
  it('lists the team pages as app.config groups them, with no way back', async () => {
    signIn(root)

    const { result, unmount } = await at('/')

    expect(result.area.value).toBe('app')
    expect(result.back.value).toBeNull()
    expect(result.sections.value.map((section) => section.labelKey)).toEqual([null])
    expect(result.items.value.map((item) => item.routeName)).toEqual([
      'dashboard',
      'projects',
      'clients',
      'consent',
      'assistant',
    ])

    unmount()
  })

  it('puts an item the config never mentions in the overflow section', async () => {
    signIn(root)
    // What `make:feature` appends at `// kit:nav`: no config edit, still visible.
    navigationItems.push({ labelKey: 'nav.dashboard', icon: 'box', routeName: 'reports' })

    try {
      const { result, unmount } = await at('/')

      expect(result.items.value.at(-1)?.routeName).toBe('reports')

      unmount()
    } finally {
      navigationItems.pop()
    }
  })

  it('lists the sections of the open project, each bound to its id', async () => {
    signIn(root)

    const { result, unmount } = await at('/projects/p1/services')

    expect(result.area.value).toBe('project')
    expect(result.back.value?.to).toEqual({ name: 'projects' })
    expect(result.items.value).toHaveLength(projectSections.length)
    expect(result.items.value.every((item) => item.params?.id === 'p1')).toBe(true)
    expect(result.sections.value.map((section) => section.labelKey)).toEqual([
      null,
      'projects.groups.banner',
      'projects.groups.monitor',
      null,
    ])

    unmount()
  })

  it('leaves a project section out when its ability is missing', async () => {
    signIn(person(['app.access', 'projects.view']))

    const { result, unmount } = await at('/projects/p1')

    const names = result.items.value.map((item) => item.routeName)
    expect(names).toContain('project-services')
    expect(names).not.toContain('project-consent')

    unmount()
  })

  it('lists the settings a person may open and leads back to where they were', async () => {
    signIn(person(['app.access', 'users.view']))

    await at('/projects').then(({ unmount }) => unmount())
    const { result, unmount } = await at('/settings/profile')

    expect(result.area.value).toBe('settings')
    expect(result.back.value?.to).toBe('/projects')
    expect(result.sections.value.map((section) => section.labelKey)).toEqual([
      'nav.sections.account',
      'nav.sections.team',
    ])
    expect(result.sections.value[1]?.items.map((item) => item.routeName)).toEqual(['users'])

    unmount()
  })

  it('shows nothing to a signed-out visitor', async () => {
    signIn(null)

    const { result, unmount } = await at('/')

    expect(result.items.value).toEqual([])
    expect(result.sections.value).toEqual([])

    unmount()
  })
})
