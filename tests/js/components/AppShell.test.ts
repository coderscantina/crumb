import { VueQueryPlugin } from '@tanstack/vue-query'
import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'
import { defineComponent, h } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'

import PageActions from '~/components/app/PageActions.vue'
import { useAuth } from '~/composables/useAuth'
import { useSidebar } from '~/composables/useSidebar'
import AppLayout from '~/layouts/AppLayout.vue'
import {
  navigationItems,
  projectNavigation,
  settingsNavigation,
  settingsNavigationItem,
} from '~/lib/access-control'
import { runtimeConfig } from '~/lib/runtime-config'

const stub = { template: '<div />' }

/**
 * Routed off the navigation lists rather than a hand-written array: the
 * sidebar renders every item in them, and a RouterLink to a name this router
 * does not know throws. A generated feature adds an item, so a fixed list
 * here would make `make:feature` fail a test that has nothing to do with it.
 */
const router = createRouter({
  history: createMemoryHistory(),
  routes: [
    ...navigationItems.map((item) => ({
      path: item.routeName === 'dashboard' ? '/' : `/${item.routeName}`,
      name: item.routeName,
      component: stub,
      meta: { layout: 'app' as const },
    })),
    { path: '/settings', name: settingsNavigationItem.routeName, component: stub },
    ...settingsNavigation
      .flatMap((group) => group.items)
      .map((item) => ({
        path: `/settings/${item.routeName}`,
        name: item.routeName,
        component: stub,
        meta: { layout: 'app' as const, area: 'settings' as const },
      })),
    ...projectNavigation(':id')
      .flatMap((group) => group.items)
      .map((item) => ({
        path: `/projects/:id/${item.routeName}`,
        name: item.routeName,
        component: stub,
        meta: { layout: 'app' as const, area: 'project' as const },
      })),
    { path: '/login', name: 'login', component: stub },
  ],
})

const root: App.Data.MeData = {
  user: {
    id: 'u',
    name: 'Mike Wallner',
    email: 'm@example.test',
    locale: 'en',
    role: 'owner',
    isRoot: true,
    emailVerified: true,
    twoFactorEnabled: false,
    lastLoginAt: null,
    createdAt: '',
    avatarUrl: null,
    pendingEmail: null,
  },
  abilities: [],
  team: { id: 'team', name: 'Team' },
  teams: [{ id: 'team', name: 'Team' }],
  brand: runtimeConfig.brand,
  client: null,
  dpaRequired: false,
  upgrade: null,
}

const mountShell = async (path = '/') => {
  const auth = useAuth()
  auth.me.value = root
  auth.ready.value = true

  await router.push(path)
  await router.isReady()

  return mount(
    defineComponent({
      setup: () => () => h(AppLayout, null, { default: () => h('p', 'page body') }),
    }),
    // The header carries the notification bell, which is a reactive query,
    // so the shell needs a query client the way the real app has one.
    { global: { plugins: [router, VueQueryPlugin] } }
  )
}

afterEach(() => {
  const auth = useAuth()
  auth.me.value = null
  auth.ready.value = false
})

describe('the app shell', () => {
  it('renders the landmarks a keyboard user navigates by', async () => {
    const wrapper = await mountShell()

    expect(wrapper.find('a[href="#main-content"]').exists()).toBe(true)
    expect(wrapper.find('main#main-content').attributes('tabindex')).toBe('-1')
    expect(wrapper.find('nav[aria-label="Main navigation"]').exists()).toBe(true)
    expect(wrapper.find('header').exists()).toBe(true)
    expect(wrapper.find('[aria-live="polite"]').exists()).toBe(true)

    wrapper.unmount()
  })

  it('marks the current page on its nav link', async () => {
    const wrapper = await mountShell()

    const current = wrapper.find('nav a[aria-current="page"]')
    expect(current.exists()).toBe(true)
    expect(current.text()).toContain('Dashboard')

    wrapper.unmount()
  })

  it('renders the page inside the shell, not instead of it', async () => {
    const wrapper = await mountShell()

    expect(wrapper.find('main#main-content').text()).toContain('page body')

    wrapper.unmount()
  })

  it('opens the canvas with the page title, named from the nav when the page sets none', async () => {
    const wrapper = await mountShell()

    expect(wrapper.find('main#main-content h1').text()).toBe('Dashboard')

    wrapper.unmount()
  })

  it('teleports a page action into the page title row', async () => {
    const auth = useAuth()
    auth.me.value = root
    auth.ready.value = true

    await router.push('/')
    await router.isReady()

    const wrapper = mount(
      defineComponent({
        setup: () => () =>
          h(AppLayout, null, {
            default: () => h(PageActions, null, { default: () => h('button', 'New post') }),
          }),
      }),
      { global: { plugins: [router, VueQueryPlugin] }, attachTo: document.body }
    )

    await wrapper.vm.$nextTick()

    expect(document.querySelector('#app-page-actions')?.textContent).toBe('New post')

    wrapper.unmount()
  })

  it('keeps the settings pages out of the team navigation and gives the phone a tab bar', async () => {
    const wrapper = await mountShell()

    const sidebarLinks = wrapper.findAll('aside#app-sidebar nav a').map((a) => a.attributes('href'))
    expect(sidebarLinks).not.toContain('/settings/account-profile')
    expect(sidebarLinks).not.toContain('/settings/users')
    // One way in, pinned under the navigation.
    expect(wrapper.find('aside#app-sidebar a[href="/settings"]').text()).toContain('Settings')

    const tabBar = wrapper.find('nav[aria-label="Quick navigation"]')
    expect(tabBar.exists()).toBe(true)
    expect(tabBar.find('a[aria-current="page"]').text()).toContain('Dashboard')
    expect(tabBar.find('button[aria-expanded]').text()).toContain('Menu')

    wrapper.unmount()
  })

  it('shows the sections of the open project in the sidebar, with the way back', async () => {
    const wrapper = await mountShell('/projects/p1/project-services')

    const nav = wrapper.find('aside#app-sidebar nav')
    expect(nav.find('a[href="/projects"]').text()).toContain('Projects')
    expect(nav.find('a[aria-current="page"]').text()).toContain('Services')
    expect(nav.find('a[href="/projects/p1/project-scans"]').exists()).toBe(true)
    expect(nav.find('a[href="/clients"]').exists()).toBe(false)

    wrapper.unmount()
  })

  it('shows the settings navigation inside settings', async () => {
    const wrapper = await mountShell('/settings/users')

    const nav = wrapper.find('aside#app-sidebar nav')
    expect(nav.find('a[aria-current="page"]').text()).toContain('Users')
    expect(nav.find('a[href="/settings/account-profile"]').exists()).toBe(true)
    expect(nav.text()).toContain('Back to the app')
    // The pinned entry would point at the page the user is already in.
    expect(wrapper.find('aside#app-sidebar a[href="/settings"]').exists()).toBe(false)

    wrapper.unmount()
  })

  it('collapses the sidebar to the rail width', async () => {
    const wrapper = await mountShell()
    const sidebar = useSidebar()

    const aside = () => wrapper.find('aside#app-sidebar')
    expect(aside().attributes('style')).toContain(`${sidebar.width.value}px`)

    sidebar.collapsed.value = true
    await wrapper.vm.$nextTick()

    expect(aside().attributes('style')).toContain('56px')
    // The label survives as an accessible name even when it is not painted.
    expect(aside().find('nav a[aria-current="page"]').text()).toContain('Dashboard')

    sidebar.collapsed.value = false
    wrapper.unmount()
  })
})
