import { describe, expect, it } from 'vitest'

import {
  buildProjectRows,
  countProjectSegments,
  filterProjectRows,
  sortProjectRows,
} from '~/lib/project-list'

const project = (
  id: string,
  name: string,
  overrides: Partial<App.Data.ProjectSummaryData> = {}
): App.Data.ProjectSummaryData => ({
  id,
  key: id,
  name,
  clientId: 'c1',
  clientName: 'Bakery',
  domains: [`${name.toLowerCase()}.example`],
  liveVersion: 1,
  publishedAt: null,
  awaitingApproval: false,
  isTemplate: false,
  environmentIds: [],
  ...overrides,
})

const issue = (type: App.Enums.AttentionType, count: number | null = null) => ({
  type,
  count,
  at: null,
})

const rows = buildProjectRows(
  [
    project('1', 'Shop'),
    project('2', 'Blog', { awaitingApproval: true, clientId: 'c2', clientName: 'Cinema' }),
    project('3', 'Draft', { liveVersion: null }),
    project('4', 'Changed'),
  ],
  [
    {
      projectId: '1',
      projectName: 'Shop',
      clientName: 'Bakery',
      issues: [issue('violations', 3), issue('install', 1), issue('texts', 2)],
    },
    { projectId: '2', projectName: 'Blog', clientName: 'Cinema', issues: [issue('approval')] },
    { projectId: '3', projectName: 'Draft', clientName: 'Bakery', issues: [issue('draft')] },
    {
      projectId: '4',
      projectName: 'Changed',
      clientName: 'Bakery',
      issues: [issue('unpublished'), issue('scan-stale')],
    },
  ],
  [
    {
      projectId: '1',
      projectName: 'Shop',
      clientName: 'Bakery',
      records: 200,
      accepted: 120,
      rejected: 50,
      previousRecords: 0,
      previousRejected: 0,
      trend: [1, 2],
    },
  ]
)

const byId = (id: string) => rows.find((row) => row.id === id)

describe('the projects list', () => {
  it('reads state, scan health and opt-in from the three answers', () => {
    expect(byId('1')).toMatchObject({
      state: 'live',
      scan: 'violations',
      violations: 3,
      missingDomains: 1,
      uncheckedLocales: 2,
      records: 200,
      optIn: 0.75,
    })
    expect(byId('2')).toMatchObject({ state: 'approval', scan: 'clean', records: 0, optIn: null })
    expect(byId('3')).toMatchObject({ state: 'draft', scan: 'none' })
    expect(byId('4')).toMatchObject({ state: 'changed', scan: 'stale', uncheckedLocales: 0 })
  })

  it('leaves the figures open until the statistics arrive', () => {
    const [row] = buildProjectRows([project('1', 'Shop')], undefined, undefined)
    expect(row).toMatchObject({ records: null, optIn: null, trend: null, scan: 'clean' })
  })

  it('counts and narrows by segment, client, scan and search', () => {
    expect(countProjectSegments(rows)).toEqual({ all: 4, attention: 4, approval: 1, draft: 1 })

    const narrow = (filter: Partial<Parameters<typeof filterProjectRows>[1]>) =>
      filterProjectRows(rows, {
        segment: 'all',
        search: '',
        clientId: null,
        scan: null,
        ...filter,
      }).map((row) => row.name)

    expect(narrow({ segment: 'approval' })).toEqual(['Blog'])
    expect(narrow({ clientId: 'c2' })).toEqual(['Blog'])
    expect(narrow({ scan: 'violations' })).toEqual(['Shop'])
    expect(narrow({ search: 'cinema' })).toEqual(['Blog'])
    expect(narrow({ search: 'draft.example' })).toEqual(['Draft'])
  })

  it('sorts by a figure with the projects that have none last, either way', () => {
    const names = (direction: 'asc' | 'desc') =>
      sortProjectRows(rows, { column: 'optIn', direction }).map((row) => row.name)

    expect(names('desc')[0]).toBe('Shop')
    expect(names('asc')[0]).toBe('Shop')
    expect(
      sortProjectRows(rows, { column: 'state', direction: 'asc' }).map((row) => row.name)
    ).toEqual(['Blog', 'Draft', 'Changed', 'Shop'])
    expect(sortProjectRows(rows, { column: 'nope', direction: 'asc' })[0]?.name).toBe('Blog')
  })
})
