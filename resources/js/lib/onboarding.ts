/**
 * The guided start: the five steps from an empty team to its first recorded
 * choice, read from `teams.onboarding`. Publishing comes before the snippet,
 * so the file a site embeds exists when the tag goes in.
 */
export const ONBOARDING_STEPS = ['client', 'project', 'publish', 'snippet', 'consent'] as const
export type OnboardingStep = (typeof ONBOARDING_STEPS)[number]

export interface OnboardingProgress {
  steps: Array<{ key: OnboardingStep; done: boolean }>
  /** The first step still open, or null when every one is done. */
  current: OnboardingStep | null
  done: number
}

export function onboardingProgress(status: App.Data.OnboardingData): OnboardingProgress {
  const reached: Record<OnboardingStep, boolean> = {
    client: status.clients > 0,
    project: status.projects > 0,
    publish: status.published,
    // A recorded choice proves the snippet is in, whatever the last check said.
    snippet: status.installed || status.consented,
    consent: status.consented,
  }
  const steps = ONBOARDING_STEPS.map((key) => ({ key, done: reached[key] }))

  return {
    steps,
    current: steps.find((step) => !step.done)?.key ?? null,
    done: steps.filter((step) => step.done).length,
  }
}
