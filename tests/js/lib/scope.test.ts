import { describe, expect, it } from 'vitest'

import {
  buildScopeTree,
  capScopeTree,
  filterScopeTree,
  findScopeProjects,
  type ScopeProject,
} from '~/lib/scope'

const project = (id: string, name: string, clientId: string, domain: string): ScopeProject => ({
  id,
  name,
  clientId,
  clientName: clientId === 'b' ? 'Bakery' : 'Zoo',
  domains: [domain],
})

const projects = [
  project('2', 'Shop', 'b', 'shop.bakery.test'),
  project('1', 'Blog', 'b', 'blog.bakery.test'),
  project('3', 'Tickets', 'z', 'tickets.zoo.test'),
]

describe('buildScopeTree', () => {
  it('sorts clients and their projects by name and keeps a client without projects', () => {
    const tree = buildScopeTree(
      [
        { id: 'z', name: 'Zoo' },
        { id: 'b', name: 'Bakery' },
        { id: 'e', name: 'Empty' },
      ],
      projects
    )

    expect(tree.map((client) => client.name)).toEqual(['Bakery', 'Empty', 'Zoo'])
    expect(tree[0]?.projects.map((entry) => entry.name)).toEqual(['Blog', 'Shop'])
    expect(tree[1]?.projects).toEqual([])
  })

  it('takes the client from the project when the clients cannot be listed', () => {
    const tree = buildScopeTree([], projects.slice(0, 2))

    expect(tree).toHaveLength(1)
    expect(tree[0]).toMatchObject({ id: 'b', name: 'Bakery' })
  })
})

describe('filterScopeTree', () => {
  const tree = buildScopeTree([], projects)

  it('keeps every project of a client that matches', () => {
    expect(filterScopeTree(tree, 'bak')[0]?.projects).toHaveLength(2)
    expect(filterScopeTree(tree, 'bak')).toHaveLength(1)
  })

  it('keeps a matching project under its client, by name or domain', () => {
    expect(filterScopeTree(tree, 'tick')).toMatchObject([{ name: 'Zoo', matched: false }])
    expect(filterScopeTree(tree, 'SHOP.bakery')[0]?.projects.map((entry) => entry.name)).toEqual([
      'Shop',
    ])
  })

  it('returns the whole tree for an empty term and nothing for no hit', () => {
    expect(filterScopeTree(tree, '  ')).toMatchObject(tree)
    expect(filterScopeTree(tree, '  ').every((client) => client.matched)).toBe(true)
    expect(filterScopeTree(tree, 'nope')).toEqual([])
  })
})

describe('capScopeTree', () => {
  const tree = buildScopeTree([{ id: 'e', name: 'Empty' }], projects)

  it('draws the clients that fit in the rows and counts the rest', () => {
    // Bakery takes three rows (itself and two projects), Empty one, Zoo two.
    expect(capScopeTree(tree, 4)).toMatchObject({
      clients: [{ name: 'Bakery' }, { name: 'Empty' }],
      hidden: 1,
    })
    expect(capScopeTree(tree, 60).hidden).toBe(0)
  })

  it('always draws the first client, however large', () => {
    expect(capScopeTree(tree, 1)).toMatchObject({ clients: [{ name: 'Bakery' }], hidden: 2 })
  })
})

describe('findScopeProjects', () => {
  it('finds by name, client or domain and stops at the limit', () => {
    expect(findScopeProjects(projects, 'zoo', 5).map((entry) => entry.name)).toEqual(['Tickets'])
    expect(findScopeProjects(projects, 'BAKERY', 1).map((entry) => entry.name)).toEqual(['Shop'])
    expect(findScopeProjects(projects, '', 2)).toHaveLength(2)
  })
})
