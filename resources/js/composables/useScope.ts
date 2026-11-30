import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { api } from '~/api'
import { useAuth } from '~/composables/useAuth'
import { useRecentProjects } from '~/composables/useRecentProjects'
import { canAccessRouteByName, hasAbilityRequirement } from '~/lib/access-control'
import { projectSectionOfRoute } from '~/lib/project-sections'
import { useReactiveQuery } from '~/lib/reactive'
import { buildScopeTree, type ScopeClient, type ScopeProject } from '~/lib/scope'
import { toastError } from '~/lib/toast-error'
import { useI18n } from '~/plugins/i18n'

/** Shared by the selector and the palette: both can ask for the same dialog. */
const creating = ref<'project' | 'client' | null>(null)

const RECENT_SHOWN = 3
const ULID = /^[0-9a-z]{26}$/i

/**
 * Where the user is and where they can go: the team, its clients and their
 * projects. The URL holds the selection (`/projects/:id/...` for a project,
 * `/projects?client=` for a client); the team is the one the session is open
 * in. A client's person gets their own client and nothing beside it, because
 * that is all the server lists for them.
 */
export function useScope() {
  const { t } = useI18n()
  const auth = useAuth()
  const route = useRoute()
  const router = useRouter()
  const recent = useRecentProjects()

  const me = auth.me
  const can = (ability: string) => hasAbilityRequirement(me.value, ability)
  const ownClient = computed(() => me.value?.client ?? null)

  // Nothing of the team opens before its DPA is accepted or an upgrade has run.
  const open = computed(() => me.value !== null && !me.value.dpaRequired && !me.value.upgrade)

  const projectsQuery = useReactiveQuery(
    'projects.list',
    () => ({ clientId: ownClient.value?.id ?? null }),
    { list: true, enabled: () => open.value && can('projects.view') }
  )
  const clientsQuery = useReactiveQuery('clients.list', undefined, {
    list: true,
    enabled: () => open.value && ownClient.value === null && can('clients.view'),
  })

  const projects = computed<ScopeProject[]>(() => projectsQuery.data.value ?? [])

  const clients = computed<ScopeClient[]>(() =>
    buildScopeTree(
      ownClient.value ? [ownClient.value] : (clientsQuery.data.value ?? []),
      projects.value
    )
  )

  const projectId = computed(() => (route.meta.area === 'project' ? String(route.params.id) : null))
  /** The open project; on a test environment, the production project it belongs to. */
  const project = computed<ScopeProject | null>(() => {
    const id = projectId.value
    if (id === null) return null
    return (
      (projectsQuery.data.value ?? []).find(
        (entry) => entry.id === id || entry.environmentIds.includes(id)
      ) ?? null
    )
  })

  /** The client the projects list is narrowed to, when its URL names one. */
  const filteredClientId = computed(() => {
    const id = route.name === 'projects' ? route.query.client : null
    return typeof id === 'string' && ULID.test(id) ? id : null
  })

  const client = computed(() => {
    const id = project.value?.clientId ?? ownClient.value?.id ?? filteredClientId.value
    return clients.value.find((entry) => entry.id === id) ?? null
  })

  const recentProjects = computed(() =>
    recent.ids.value
      .filter((id) => id !== project.value?.id)
      .flatMap((id) => projects.value.find((entry) => entry.id === id) ?? [])
      .slice(0, RECENT_SHOWN)
  )

  /** Opens a project, on the section the user is reading when the next one has it too. */
  const selectProject = (id: string) => {
    const section = projectSectionOfRoute(route.name)
    const keep = section !== null && canAccessRouteByName(String(route.name), { me: me.value })

    return router.push({ name: keep ? String(route.name) : 'project', params: { id } })
  }

  const selectClient = (id: string) =>
    router.push({ name: 'projects', query: ownClient.value ? {} : { client: id } })

  /**
   * The current team opens its dashboard. Another team reloads the app: every
   * cached list, live query and roster belongs to the team being left, and a
   * fresh start is the one way to be sure none of it shows in the next one.
   */
  const selectTeam = async (id: string) => {
    if (id === me.value?.team?.id) return router.push({ name: 'dashboard' })

    try {
      await api.teams.switch(id)
      window.location.assign('/')
    } catch (error) {
      toastError(t, 'shell.teamSwitchError', error)
    }
  }

  return {
    team: computed(() => me.value?.team ?? null),
    teams: computed(() => me.value?.teams ?? []),
    clients,
    projects,
    client,
    project,
    projectId,
    filteredClientId,
    recentProjects,
    /** True until the lists the selection is read from have arrived. */
    loading: computed(
      () =>
        (projectsQuery.isPending.value && projectsQuery.fetchStatus.value !== 'idle') ||
        (clientsQuery.isPending.value && clientsQuery.fetchStatus.value !== 'idle')
    ),
    failed: computed(() => projectsQuery.isError.value || clientsQuery.isError.value),
    retry: () => Promise.all([projectsQuery.refetch(), clientsQuery.refetch()]),
    canCreateProject: computed(
      () => open.value && ownClient.value === null && can('projects.manage')
    ),
    canCreateClient: computed(
      () => open.value && ownClient.value === null && can('clients.manage')
    ),
    creating,
    selectProject,
    selectClient,
    selectTeam,
  }
}
