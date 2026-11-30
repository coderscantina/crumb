import type { MaybeRefOrGetter } from 'vue'

import { useAuth } from '~/composables/useAuth'
import { hasAbilityRequirement } from '~/lib/access-control'

interface ProjectRights {
  clientId: string
  clientRights: App.Enums.ClientRights
  /** Set on a test environment, which the right to edit publishes and deletes (0026). */
  parentId?: string | null
}

/**
 * What the signed-in person may do with one project, mirroring
 * ProjectPolicy: the agency's people follow their abilities, a client's
 * person is narrowed by the client's rights (decision 0003). The server
 * decides; this only keeps buttons that would answer 403 off the screen.
 */
export function useProjectAccess(project: MaybeRefOrGetter<ProjectRights | null | undefined>) {
  const auth = useAuth()
  const can = (ability: string) => hasAbilityRequirement(auth.me.value, ability)
  const client = computed(() => auth.me.value?.client ?? null)

  const ownClientEdits = computed(() => {
    const row = toValue(project)
    if (!row) return false
    return (
      client.value === null || (client.value.id === row.clientId && row.clientRights === 'edit')
    )
  })

  const canEdit = computed(() => can('projects.manage') && ownClientEdits.value)
  const isTest = computed(() => Boolean(toValue(project)?.parentId))

  return {
    /** The agency's own people, as opposed to a client's. */
    isAgency: computed(() => client.value === null),
    canEdit,
    canPublish: computed(() =>
      isTest.value ? canEdit.value : can('projects.publish') && ownClientEdits.value
    ),
    /** Promoting a test environment is a publish of production, which shares its client and rights. */
    canPromote: computed(() => can('projects.publish') && ownClientEdits.value),
    canApprove: computed(() => {
      const row = toValue(project)
      return (
        row !== null &&
        row !== undefined &&
        client.value?.id === row.clientId &&
        row.clientRights === 'approve'
      )
    }),
  }
}
