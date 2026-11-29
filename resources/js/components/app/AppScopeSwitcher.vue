<script setup lang="ts">
import { api } from '~/api'
import AppScopeStep, { type ScopeOption } from '~/components/app/AppScopeStep.vue'
import Icon from '~/components/Icon.vue'
import { Badge } from '~/components/ui/badge'
import { useAuth } from '~/composables/useAuth'
import { canAccessRouteByName } from '~/lib/access-control'
import { useReactiveQuery } from '~/lib/reactive'
import { toastError } from '~/lib/toast-error'
import { useI18n } from '~/plugins/i18n'

/**
 * The top bar's scope, one step each: team, client, project. The client and
 * project come from the route (an open project, or `?client=` on the project
 * list), so a reload or a shared link shows the same scope. Picking a client
 * opens its project list; picking a project opens it on the tab already open.
 * `compact` is the phone's version: the project step alone, whose list names
 * each project's client. Teams switch from the account menu there.
 */
defineProps<{ compact?: boolean }>()

const { t } = useI18n()
const auth = useAuth()
const route = useRoute()
const router = useRouter()

const me = computed(() => auth.me.value)
const team = computed(() => me.value?.team ?? null)
const teams = computed(() => me.value?.teams ?? [])
/** Set when a client's person signs in: their client is fixed. */
const ownClient = computed(() => me.value?.client ?? null)

const listsClients = computed(
  () => ownClient.value === null && canAccessRouteByName('clients', { me: me.value })
)
const listsProjects = computed(() => canAccessRouteByName('projects', { me: me.value }))

const projectId = computed(() => (route.name === 'project' ? String(route.params.id) : null))
const project = useReactiveQuery('projects.show', () => ({ projectId: projectId.value ?? '' }), {
  enabled: () => projectId.value !== null,
})
const openProject = computed(() => (projectId.value ? (project.data.value ?? null) : null))

const queryClient = computed(() =>
  route.name === 'projects' && typeof route.query.client === 'string' ? route.query.client : null
)
const clientId = computed(
  () => ownClient.value?.id ?? openProject.value?.clientId ?? queryClient.value
)

// The lists load the first time they are needed and stay live after that.
const clientOpen = ref(false)
const projectOpen = ref(false)
const clientsWanted = ref(false)
const projectsWanted = ref(false)
watchEffect(() => {
  if (clientOpen.value || queryClient.value) clientsWanted.value = true
  if (projectOpen.value) projectsWanted.value = true
})

const clients = useReactiveQuery('clients.list', undefined, {
  list: true,
  enabled: () => listsClients.value && clientsWanted.value,
})
const projects = useReactiveQuery('projects.list', () => ({ clientId: clientId.value }), {
  list: true,
  enabled: () => listsProjects.value && projectsWanted.value,
})

const clientName = computed(
  () =>
    ownClient.value?.name ??
    openProject.value?.clientName ??
    clients.data.value?.find((client) => client.id === clientId.value)?.name ??
    null
)

const teamOptions = computed<ScopeOption[]>(() =>
  teams.value.map((entry) => ({ id: entry.id, label: entry.name }))
)
const clientOptions = computed<ScopeOption[]>(() => [
  { id: null, label: t('scope.allClients') },
  ...(clients.data.value ?? []).map((client) => ({
    id: client.id,
    label: client.name,
    hint: t('scope.projectCount', { count: client.projects }),
  })),
])
const projectOptions = computed<ScopeOption[]>(() =>
  (projects.data.value ?? []).map((entry) => ({
    id: entry.id,
    label: entry.name,
    hint: clientId.value ? entry.domains.join(', ') : entry.clientName,
  }))
)

/**
 * A team switch reloads the app: every cached list, live query and roster
 * belongs to the team being left, and a fresh start is the one way to be
 * sure none of it is shown in the next one.
 */
const switchTeam = async (teamId: string | null) => {
  if (!teamId) return
  try {
    await api.teams.switch(teamId)
    window.location.assign('/')
  } catch (error) {
    toastError(t, 'shell.teamSwitchError', error)
  }
}

const pickClient = (id: string | null) =>
  router.push({ name: 'projects', query: id ? { client: id } : {} })

const pickProject = (id: string | null) => {
  if (!id) return
  const tab = route.name === 'project' ? route.query.tab : undefined
  return router.push({ name: 'project', params: { id }, query: tab ? { tab } : {} })
}
</script>

<template>
  <nav
    v-if="team"
    class="flex min-w-0 items-center gap-1"
    :aria-label="t('scope.label')"
  >
    <AppScopeStep
      v-if="!compact"
      :kind="t('scope.team')"
      :label="team.name"
      :options="teams.length > 1 ? teamOptions : undefined"
      :selected="team.id"
      @select="switchTeam"
    >
      <template #leading>
        <span
          class="flex size-5 shrink-0 items-center justify-center rounded-md bg-accent text-xs font-semibold text-accent-foreground"
          aria-hidden="true"
        >
          {{ team.name.charAt(0).toUpperCase() }}
        </span>
      </template>
      <template #trailing>
        <Badge
          variant="surface"
          size="sm"
          class="font-medium text-muted max-md:hidden"
        >
          {{ t('scope.team') }}
        </Badge>
      </template>
    </AppScopeStep>

    <template v-if="!compact && (ownClient || listsClients)">
      <span
        class="text-muted select-none"
        aria-hidden="true"
        >/</span
      >
      <AppScopeStep
        v-model:open="clientOpen"
        :kind="t('scope.client')"
        :label="clientName ?? t('scope.allClients')"
        :empty="clientName === null"
        :options="ownClient ? undefined : clientOptions"
        :selected="clientId"
        :loading="clients.isPending.value"
        :search-placeholder="t('scope.findClient')"
        @select="pickClient"
      >
        <template #footer>
          <RouterLink
            :to="{ name: 'clients' }"
            class="flex items-center gap-2 rounded-sm px-2 py-1.5 text-sm text-primary hover:bg-fill"
          >
            <Icon name="lucide:building" />
            {{ t('scope.manageClients') }}
          </RouterLink>
        </template>
      </AppScopeStep>
    </template>

    <template v-if="listsProjects">
      <span
        v-if="!compact"
        class="text-muted select-none"
        aria-hidden="true"
        >/</span
      >
      <AppScopeStep
        v-model:open="projectOpen"
        :kind="t('scope.project')"
        :label="openProject?.name ?? t('scope.pickProject')"
        :empty="openProject === null"
        :options="projectOptions"
        :selected="projectId"
        :loading="projects.isPending.value"
        :search-placeholder="t('scope.findProject')"
        @select="pickProject"
      >
        <template #footer>
          <RouterLink
            :to="{ name: 'projects', query: clientId && !ownClient ? { client: clientId } : {} }"
            class="flex items-center gap-2 rounded-sm px-2 py-1.5 text-sm text-primary hover:bg-fill"
          >
            <Icon name="lucide:layout-list" />
            {{ t('scope.allProjects') }}
          </RouterLink>
        </template>
      </AppScopeStep>
    </template>
  </nav>
</template>
