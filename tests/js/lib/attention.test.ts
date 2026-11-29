import { describe, expect, it } from 'vitest'

import { clientAttention } from '~/lib/attention'

const issue = (type: App.Enums.AttentionType): App.Data.AttentionIssueData => ({
  type,
  count: null,
  at: null,
})
const project = (
  projectName: string,
  types: App.Enums.AttentionType[]
): App.Data.ProjectAttentionData => ({
  projectId: projectName,
  projectName,
  clientName: 'Client',
  issues: types.map(issue),
})

describe('client attention', () => {
  it('keeps what waits for the client and problems on their sites, most urgent first', () => {
    const shown = clientAttention([
      project('draft', ['draft', 'texts']),
      project('waiting', ['approval', 'scan-missing']),
      project('broken', ['scan-failed', 'install']),
    ])

    expect(shown.map((row) => [row.projectName, row.issues.map((one) => one.type)])).toEqual([
      ['broken', ['install']],
      ['waiting', ['approval']],
    ])
  })
})
