import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { defineComponent, h, ref } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'

import { useAuth } from '~/composables/useAuth'
import { useCurrentPageMeta, usePageMeta } from '~/composables/usePageMeta'
import { runtimeConfig } from '~/lib/runtime-config'

const page = (title: string) =>
  defineComponent({
    setup() {
      usePageMeta(() => ({ title }))
      return () => h('div')
    },
  })

const router = createRouter({
  history: createMemoryHistory(),
  routes: [{ path: '/', name: 'dashboard', component: { template: '<div />' } }],
})

const readMeta = async () => {
  await router.push('/')
  await router.isReady()

  let meta: ReturnType<typeof useCurrentPageMeta> | undefined

  const wrapper = mount(
    defineComponent({
      setup() {
        meta = useCurrentPageMeta()
        return () => h('div')
      },
    }),
    { global: { plugins: [router] } }
  )

  return { meta: meta!, unmount: () => wrapper.unmount() }
}

describe('usePageMeta', () => {
  it('publishes the page title and sets the document title', async () => {
    const reader = await readMeta()
    const wrapper = mount(page('Reports'))

    expect(reader.meta.title.value).toBe('Reports')
    expect(document.title).toBe('Reports · crumb')

    wrapper.unmount()
    reader.unmount()
  })

  it("ends the document title with the agency's name in a branded team", () => {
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
      brand: { ...runtimeConfig.brand, name: 'Acme Agency', whiteLabel: true },
      client: null,
      dpaRequired: false,
      upgrade: null,
    }
    const wrapper = mount(page('Projects'))

    expect(document.title).toBe('Projects · Acme Agency')

    wrapper.unmount()
    expect(document.title).toBe('Acme Agency')
    auth.me.value = null
  })

  it('keeps the incoming title when the leaving page unmounts late', async () => {
    const reader = await readMeta()

    const leaving = mount(page('Old'))
    const arriving = mount(page('New'))

    // Vue tears the old page down after the new one is set up, which is
    // exactly the order that would blank the header without the ownership check.
    leaving.unmount()

    expect(reader.meta.title.value).toBe('New')

    arriving.unmount()
    reader.unmount()
  })

  it('has no trail unless the page declares one', async () => {
    const reader = await readMeta()
    const wrapper = mount(page('Reports'))

    expect(reader.meta.breadcrumbs.value).toEqual([])

    wrapper.unmount()
    reader.unmount()
  })

  it('follows a reactive title', async () => {
    const reader = await readMeta()
    const title = ref('Loading…')

    const wrapper = mount(
      defineComponent({
        setup() {
          usePageMeta(() => ({ title: title.value }))
          return () => h('div')
        },
      })
    )

    title.value = 'Post 12'
    await wrapper.vm.$nextTick()

    expect(reader.meta.title.value).toBe('Post 12')

    wrapper.unmount()
    reader.unmount()
  })
})
