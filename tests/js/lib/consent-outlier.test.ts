import { describe, expect, it } from 'vitest'

import { pickOutlier } from '~/lib/consent-outlier'

const project = (name: string, records: number, rejected: number) => ({ name, records, rejected })

describe('consent outlier', () => {
  it('leaves out projects under the minimum number of choices', () => {
    const outlier = pickOutlier([
      project('busy', 1000, 300),
      project('tiny', 3, 3),
      project('steady', 500, 50),
    ])

    expect(outlier).toEqual(project('busy', 1000, 300))
  })

  it('says when too few projects reach the minimum, and nothing for a single project', () => {
    expect(pickOutlier([project('busy', 1000, 300), project('tiny', 3, 3)])).toBe('too-few')
    expect(pickOutlier([project('busy', 1000, 300), project('empty', 0, 0)])).toBeNull()
  })
})
