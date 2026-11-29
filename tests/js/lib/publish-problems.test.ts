import { describe, expect, it } from 'vitest'

import en from '~/i18n/en.json'
import { PROBLEM_SECTIONS, problemSection } from '~/lib/publish-problems'

describe('publish problems', () => {
  it('names the section that fixes every problem the review can show', () => {
    expect(Object.keys(en.projects.problems).filter((key) => !(key in PROBLEM_SECTIONS))).toEqual(
      []
    )
  })

  it('links the TCF banner rules to the theme and the TCF settings to the TCF tab', () => {
    expect(problemSection('projects.problems.tcfLayout')).toBe('theme')
    expect(problemSection('projects.problems.tcfSettingsButton')).toBe('tcf')
    expect(problemSection('projects.problems.tcfGroupLink')).toBe('settings')
    expect(problemSection('projects.problems.consentModeAdvanced')).toBe('services')
  })
})
