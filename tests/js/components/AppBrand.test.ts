import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import AppBrand from '~/components/app/AppBrand.vue'
import { useAuth } from '~/composables/useAuth'
import { runtimeConfig } from '~/lib/runtime-config'

const router = createRouter({
  history: createMemoryHistory(),
  routes: [{ path: '/', name: 'dashboard', component: { template: '<div />' } }],
})

const signInWith = (brand: Partial<App.Data.BrandData>) => {
  const auth = useAuth()
  auth.me.value = {
    user: {
      id: 'u',
      name: 'Client Person',
      email: 'c@example.test',
      locale: 'en',
      role: 'client',
      isRoot: false,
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
    brand: { ...runtimeConfig.brand, ...brand },
    client: null,
    dpaRequired: false,
    upgrade: null,
  }
}

const mountBrand = () => mount(AppBrand, { global: { plugins: [router] } })

afterEach(() => {
  useAuth().me.value = null
})

describe('AppBrand', () => {
  it('shows crumb and its mark while nothing replaces them', () => {
    const wrapper = mountBrand()

    expect(wrapper.text()).toBe('crumb')
    expect(wrapper.find('img').exists()).toBe(false)
    expect(wrapper.find('svg').exists()).toBe(true)
  })

  it("shows the agency's name and logo in its team", () => {
    signInWith({ name: 'Acme Agency', logoUrl: '/logo.png', whiteLabel: true })
    const wrapper = mountBrand()

    expect(wrapper.text()).toBe('Acme Agency')
    expect(wrapper.find('img').attributes('src')).toBe('/logo.png')
    expect(wrapper.find('svg').exists()).toBe(false)
  })

  it("keeps crumb's mark beside the agency's name when it has no logo", () => {
    signInWith({ name: 'acme', whiteLabel: true })
    const wrapper = mountBrand()

    expect(wrapper.text()).toBe('acme')
    expect(wrapper.find('svg').exists()).toBe(true)
  })
})
