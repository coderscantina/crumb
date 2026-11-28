import { describe, expect, it } from 'vitest'

import { buildScopeTree, filterScopeTree, type ScopeProject } from '~/lib/scope'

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
