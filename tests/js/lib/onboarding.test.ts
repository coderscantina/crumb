import { describe, expect, it } from 'vitest'

import { onboardingProgress } from '~/lib/onboarding'

const status = (overrides: Partial<App.Data.OnboardingData> = {}): App.Data.OnboardingData => ({
  clients: 0,
  projects: 0,
  projectId: null,
  pointerUrl: null,
  published: false,
  installed: false,
  consented: false,
  ...overrides,
})

describe('the guided start', () => {
  it('opens on the first step a team has not reached', () => {
    expect(onboardingProgress(status())).toMatchObject({ current: 'client', done: 0 })
    expect(onboardingProgress(status({ clients: 1, projects: 2 })).current).toBe('publish')
    expect(onboardingProgress(status({ clients: 1, projects: 1, published: true })).current).toBe(
      'snippet'
    )
  })

  it('takes a recorded choice as proof of the snippet, and is then done', () => {
    const progress = onboardingProgress(
      status({ clients: 1, projects: 1, published: true, consented: true })
    )

    expect(progress).toMatchObject({ current: null, done: 5 })
  })
})
