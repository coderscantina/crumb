import { useLocalStorage } from '@vueuse/core'

import { useAuth } from '~/composables/useAuth'
import { hasAbilityRequirement } from '~/lib/access-control'
import { onboardingProgress } from '~/lib/onboarding'
import { useReactiveQuery } from '~/lib/reactive'

/**
 * Whether the dashboard leads with a first-run block: the guided start for
 * the agency's people until the team has its first recorded choice, the
 * welcome for a client's person until they put it away. Putting either away
 * is remembered on this device, per team.
 */
export function useOnboarding() {
  const auth = useAuth()
  const teamId = computed(() => auth.me.value?.team?.id ?? '')

  const dismissed = useLocalStorage<string[]>('crumb.onboarding.dismissed', [])
  const welcomedIn = useLocalStorage<string[]>('crumb.welcome.dismissed', [])

  /** The agency's people who can create a project are the ones the guide speaks to. */
  const guided = computed(
    () =>
      auth.me.value !== null &&
      auth.me.value.client === null &&
      hasAbilityRequirement(auth.me.value, 'projects.manage')
  )

  const query = useReactiveQuery('teams.onboarding', undefined, { enabled: guided })

  const complete = computed(() =>
    query.data.value ? onboardingProgress(query.data.value).current === null : false
  )

  return {
    status: computed(() => query.data.value ?? null),
    /** True until it is known whether the guide shows, so the dashboard never flashes its zeros first. */
    pending: computed(() => guided.value && query.isPending.value),
    guiding: computed(
      () =>
        guided.value &&
        query.data.value !== undefined &&
        !complete.value &&
        !dismissed.value.includes(teamId.value)
    ),
    dismiss: () => {
      dismissed.value = [...dismissed.value, teamId.value]
    },
    welcomed: computed(() => welcomedIn.value.includes(teamId.value)),
    welcome: () => {
      welcomedIn.value = [...welcomedIn.value, teamId.value]
    },
  }
}
