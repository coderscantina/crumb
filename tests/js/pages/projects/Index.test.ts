import { describe, expect, it } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import Index from '~/pages/projects/Index.vue'

import { mountWithQuery } from '../../support/harness'

const stub = { template: '<div />' }

const router = createRouter({
  history: createMemoryHistory(),
  routes: [
    { path: '/projects', name: 'projects', component: stub },
    { path: '/projects/:id', name: 'project', component: stub },
    { path: '/projects/:id/scans', name: 'project-scans', component: stub },
  ],
})

describe('Projects page', () => {
  it('lists every project with its client and where its banner stands', async () => {
    await router.push('/projects')
    await router.isReady()

    const { wrapper } = mountWithQuery(Index, {
      plugins: [router],
      seed: [
        [
          ['rq', 'projects.list', { clientId: null }],
          [
            {
              id: '1',
              key: 'abc123',
              name: 'Shop',
              clientId: 'c',
              clientName: 'Bakery',
              domains: ['shop.example.com'],
              liveVersion: 4,
              publishedAt: null,
              awaitingApproval: false,
            },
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
    expect(wrapper.text()).toContain('Bakery')
    expect(wrapper.get('[title="Version 4"]').text()).toBe('Live')
    expect(wrapper.findAll('tbody tr')[0]?.text()).toContain('Waiting for approval')
    wrapper.unmount()
  })
})
