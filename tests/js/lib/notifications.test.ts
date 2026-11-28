import { describe, expect, it } from 'vitest'

import { notificationRoute } from '~/lib/notifications'

describe('notificationRoute', () => {
  it('leads a scan finding to the scans of its project', () => {
    expect(notificationRoute({ type: 'scans.violations', data: { projectId: 'p1' } })).toEqual({
      name: 'project-scans',
      params: { id: 'p1' },
    })
  })

  it('leads a publishing notification to the overview of its project', () => {
    expect(
      notificationRoute({ type: 'publishing.approval_requested', data: { projectId: 'p1' } })
    ).toEqual({ name: 'project', params: { id: 'p1' } })
  })

  it('falls back to the list for a row without a project, and to nothing for an unknown type', () => {
    expect(notificationRoute({ type: 'scans.violations', data: {} })).toEqual({ name: 'projects' })
    expect(notificationRoute({ type: 'something.new', data: {} })).toBeUndefined()
  })
})
