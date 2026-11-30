import type { MaybeRefOrGetter } from 'vue'

import { useProjectAccess } from '~/composables/useProjectAccess'
import { useReactiveQuery } from '~/lib/reactive'

/**
 * Where a project stands between its editors and its visitors:
 *
 * - `draft`: never published
 * - `pending`: a publish waits for the client's approval
 * - `changed`: live, and the project has moved on from what is live
 * - `live`: live, and nothing waits
 */
export type PublishState = 'draft' | 'pending' | 'changed' | 'live'

/**
 * A project's publish state and what the next publish would do, from the
 * same compile the server publishes with (`projects.preview`). Every place
 * that offers or explains a publish reads this, so they never disagree.
 */
export function useProjectPublish(project: MaybeRefOrGetter<App.Data.ProjectData>) {
  const access = useProjectAccess(project)
  const query = useReactiveQuery('projects.preview', () => ({ projectId: toValue(project).id }))

  /** Never another project's preview while the next one loads. */
  const preview = computed(() =>
    query.data.value?.config.project === toValue(project).key ? query.data.value : undefined
  )

  const state = computed<PublishState>(() => {
    const row = toValue(project)
    if (row.pending) return 'pending'
    if (row.liveVersion === null) return 'draft'
    return preview.value && !preview.value.unchanged ? 'changed' : 'live'
  })

  /** The agency publishes for a client that approves first; a test environment never waits. */
  const clientApproves = computed(
    () =>
      toValue(project).clientRights === 'approve' &&
      access.isAgency.value &&
      toValue(project).parentId === null
  )

  /**
   * Nothing a visitor would notice: the publish goes live without the
   * client's approval (decision 0003, amendment of 2026-11-29).
   */
  const unnoticed = computed(
    () =>
      toValue(project).liveVersion !== null &&
      preview.value !== undefined &&
      preview.value.changes.length === 0
  )

  const needsApproval = computed(() => clientApproves.value && !unnoticed.value)

  /** No service asks for consent: the banner would ask visitors about nothing. */
  const nothingToConsent = computed(
    () =>
      preview.value !== undefined &&
      preview.value.config.services.every((service) => service.category === 'necessary')
  )

  return {
    access,
    preview,
    state,
    needsApproval,
    /** The client approves first, but this publish skips it. */
    skipsApproval: computed(() => clientApproves.value && unnoticed.value),
    nothingToConsent,
    isLoading: computed(() => preview.value === undefined && !query.isError.value),
    isError: query.isError,
    refetch: query.refetch,
    problems: computed(() => preview.value?.problems ?? []),
    changes: computed(() => preview.value?.changes ?? []),
    /** Something to publish, or to ask the client for again. */
    hasChanges: computed(() => preview.value !== undefined && !preview.value.unchanged),
  }
}
