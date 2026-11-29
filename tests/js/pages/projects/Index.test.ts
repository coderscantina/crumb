import { beforeEach, describe, expect, it, vi } from 'vitest'

import Index from '~/pages/projects/Index.vue'

import { mountWithQuery } from '../../support/harness'

const route = { query: {} as Record<string, string> }

vi.mock('vue-router', async (importOriginal) => ({
  ...(await importOriginal<typeof import('vue-router')>()),
  useRoute: () => route,
}))

const shop = {
  id: '1',
  key: 'abc123',
  name: 'Shop',
  clientId: 'c',
  clientName: 'Bakery',
  domains: ['shop.example.com'],
  liveVersion: 4,
  publishedAt: null,
  awaitingApproval: false,
}

describe('Projects page', () => {
  beforeEach(() => {
    route.query = {}
  })

  it('lists every project with its client and what is live', () => {
    const { wrapper } = mountWithQuery(Index, {
      seed: [
        [
          ['rq', 'projects.list', { clientId: null }],
          [
            shop,
            {
              id: '2',
              key: 'def456',
              name: 'Blog',
              clientId: 'c',
              clientName: 'Bakery',
              domains: [],
              liveVersion: null,
              publishedAt: null,
              awaitingApproval: true,
            },
          ],
        ],
      ],
    })

    expect(wrapper.get('table').attributes('aria-label')).toBe('Projects')
    expect(wrapper.text()).toContain('Shop')
    expect(wrapper.text()).toContain('Version 4')
    expect(wrapper.text()).toContain('Waiting for approval')
    wrapper.unmount()
  })

  it("lists one client's projects with ?client= and drops the client column", () => {
    route.query = { client: 'c' }
    const { wrapper } = mountWithQuery(Index, {
      seed: [[['rq', 'projects.list', { clientId: 'c' }], [shop]]],
    })

    expect(wrapper.text()).toContain('Shop')
    expect(wrapper.findAll('th')).toHaveLength(3)
    wrapper.unmount()
  })
})
