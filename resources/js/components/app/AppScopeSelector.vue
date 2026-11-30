<script setup lang="ts">
import AppScopeStep from '~/components/app/AppScopeStep.vue'
import ClientDialog from '~/components/clients/ClientDialog.vue'
import Icon from '~/components/Icon.vue'
import CreateProjectDialog from '~/components/projects/CreateProjectDialog.vue'
import { CommandGroup, CommandItem } from '~/components/ui/command'
import { useAuth } from '~/composables/useAuth'
import { useScope } from '~/composables/useScope'
import { capScopeTree, filterScopeTree } from '~/lib/scope'
import { useI18n } from '~/plugins/i18n'

/**
 * Where you are and where you can go, as three steps: team, client, project,
 * each its own searchable list. Picking a client narrows the project step;
 * picking a project keeps the section the user is on. A client's person sees
 * their client as a label. Narrow bars show only the project step. The URL
 * holds the selection, so this only navigates.
 */
const { t } = useI18n()
const auth = useAuth()
const router = useRouter()
const scope = useScope()

/** Rows drawn at once in a list. Search reaches the rest. */
const ROWS = 60

const ownClient = computed(() => auth.me.value?.client ?? null)
const resolving = computed(
  () => scope.projectId.value !== null && scope.project.value === null && scope.loading.value
)

const initial = (name: string) => name.trim().charAt(0).toUpperCase() || '?'
const includes = (value: string, term: string) =>
  value.toLocaleLowerCase().includes(term.trim().toLocaleLowerCase())

const teamOpen = ref(false)
const teamTerm = ref('')
const teams = computed(() =>
  scope.teams.value.filter((team) => includes(team.name, teamTerm.value))
)

const clientOpen = ref(false)
const clientTerm = ref('')
const matchingClients = computed(() =>
  scope.clients.value.filter((client) => includes(client.name, clientTerm.value))
)
const clients = computed(() => matchingClients.value.slice(0, ROWS))

const projectOpen = ref(false)
const projectTerm = ref('')
/** Only the chosen client's projects once a client is picked, every client's otherwise. */
const projectTree = computed(() =>
  (scope.client.value ? [scope.client.value] : scope.clients.value).filter(
    (client) => client.projects.length > 0
  )
)
const cappedProjects = computed(() =>
  capScopeTree(filterScopeTree(projectTree.value, projectTerm.value), ROWS)
)
/** Recent projects reach past the chosen client, so they stay until the user types. */
const recentProjects = computed(() =>
  projectTerm.value.trim() === '' ? scope.recentProjects.value : []
)

/** Closes whichever step is open, then goes. */
const go = (action: () => unknown) => {
  teamOpen.value = clientOpen.value = projectOpen.value = false
  void action()
}

const create = (kind: 'project' | 'client') => go(() => (scope.creating.value = kind))

const creatingProject = computed({
  get: () => scope.creating.value === 'project',
  set: (value) => (scope.creating.value = value ? 'project' : null),
})
const creatingClient = computed({
  get: () => scope.creating.value === 'client',
  set: (value) => (scope.creating.value = value ? 'client' : null),
})
</script>

<template>
  <nav
    v-if="auth.ready.value && scope.team.value"
    class="flex min-w-0 items-center gap-1"
    :aria-label="t('scope.label')"
  >
    <div class="flex max-w-48 min-w-0 shrink-[2] items-center @max-xl:hidden">
      <AppScopeStep
        v-model:open="teamOpen"
        v-model:term="teamTerm"
        :kind="t('scope.team')"
        :value="scope.team.value.name"
        :prompt="t('scope.noTeam')"
        :placeholder="t('scope.findTeam')"
        :interactive="scope.teams.value.length > 1"
      >
        <template #leading>
          <span
            class="grid size-6 shrink-0 place-items-center rounded-md bg-accent text-xs font-bold text-accent-foreground"
            aria-hidden="true"
          >
            {{ initial(scope.team.value.name) }}
          </span>
        </template>

        <p
          v-if="teams.length === 0"
          class="px-4 py-6 text-center text-sm text-muted"
        >
          {{ t('scope.noMatch', { term: teamTerm.trim() }) }}
        </p>
        <CommandGroup v-else>
          <CommandItem
            v-for="team in teams"
            :key="team.id"
            :value="`team:${team.id}`"
            class="gap-3 max-sm:min-h-10"
            @select="go(() => scope.selectTeam(team.id))"
          >
            <span
              class="grid size-5 shrink-0 place-items-center rounded-md text-2xs font-bold"
              :class="
                team.id === scope.team.value?.id
                  ? 'bg-accent text-accent-foreground in-data-highlighted:bg-accent-foreground in-data-highlighted:text-accent'
                  : 'bg-fill-strong text-primary'
              "
              aria-hidden="true"
            >
              {{ initial(team.name) }}
            </span>
            <span class="min-w-0 flex-1 truncate">{{ team.name }}</span>
            <Icon
              v-if="team.id === scope.team.value?.id"
              name="lucide:check"
              :aria-label="t('scope.current')"
            />
          </CommandItem>
        </CommandGroup>
      </AppScopeStep>
    </div>

    <span
      class="shrink-0 text-muted/60 select-none @max-xl:hidden"
      aria-hidden="true"
    >
      /
    </span>

    <div class="flex max-w-56 min-w-0 shrink items-center @max-xl:hidden">
      <AppScopeStep
        v-model:open="clientOpen"
        v-model:term="clientTerm"
        :kind="t('scope.client')"
        :value="ownClient?.name ?? scope.client.value?.name ?? null"
        :prompt="t('scope.pickClient')"
        :placeholder="t('scope.findClient')"
        :interactive="ownClient === null"
        :resolving="resolving"
        :loading="scope.loading.value"
        :failed="scope.failed.value"
        @retry="scope.retry()"
      >
        <p
          v-if="clientTerm.trim() !== '' && clients.length === 0"
          class="px-4 py-6 text-center text-sm text-muted"
        >
          {{ t('scope.noMatch', { term: clientTerm.trim() }) }}
        </p>
        <p
          v-else-if="clients.length === 0"
          class="px-4 py-5 text-center text-sm text-muted"
        >
          {{ scope.canCreateClient.value ? t('scope.noClients') : t('scope.nothing') }}
        </p>
        <CommandGroup v-else>
          <CommandItem
            v-if="scope.client.value && clientTerm.trim() === ''"
            value="client:all"
            class="gap-3 max-sm:min-h-10"
            @select="go(() => router.push({ name: 'projects' }))"
          >
            <Icon
              name="lucide:layers"
              class="text-muted in-data-highlighted:text-accent-foreground"
              aria-hidden="true"
            />
            <span class="min-w-0 flex-1 truncate">{{ t('scope.allClients') }}</span>
          </CommandItem>
          <CommandItem
            v-for="client in clients"
            :key="client.id"
            :value="`client:${client.id}`"
            class="gap-3 max-sm:min-h-10"
            @select="go(() => scope.selectClient(client.id))"
          >
            <Icon
              name="lucide:building-2"
              class="text-muted in-data-highlighted:text-accent-foreground"
              aria-hidden="true"
            />
            <span class="min-w-0 flex-1 truncate">{{ client.name }}</span>
            <Icon
              v-if="client.id === scope.client.value?.id"
              name="lucide:check"
              :aria-label="t('scope.current')"
            />
            <span
              v-else
              class="shrink-0 text-xs text-muted in-data-highlighted:text-accent-foreground"
            >
              {{ t('scope.projectCount', { count: client.projects.length }) }}
            </span>
          </CommandItem>
        </CommandGroup>

        <p
          v-if="matchingClients.length > clients.length"
          class="px-3 pt-1 pb-3 text-sm text-muted"
        >
          {{ t('scope.more', { count: matchingClients.length - clients.length }) }}
        </p>

        <CommandGroup
          v-if="clientTerm.trim() === '' && scope.canCreateClient.value"
          class="sticky bottom-0 border-t border-border bg-popover"
        >
          <CommandItem
            value="create:client"
            class="gap-3 max-sm:min-h-10"
            @select="create('client')"
          >
            <Icon
              name="lucide:plus"
              class="text-muted in-data-highlighted:text-accent-foreground"
              aria-hidden="true"
            />
            {{ t('clients.create') }}
          </CommandItem>
        </CommandGroup>
      </AppScopeStep>
    </div>

    <span
      class="shrink-0 text-muted/60 select-none @max-xl:hidden"
      aria-hidden="true"
    >
      /
    </span>

    <div class="flex max-w-72 min-w-0 items-center">
      <AppScopeStep
        v-model:open="projectOpen"
        v-model:term="projectTerm"
        :kind="t('scope.project')"
        :value="scope.project.value?.name ?? null"
        :prompt="t('scope.pickProject')"
        :placeholder="t('scope.findProject')"
        interactive
        :resolving="resolving"
        :loading="scope.loading.value"
        :failed="scope.failed.value"
        @retry="scope.retry()"
      >
        <CommandGroup
          v-if="recentProjects.length > 0"
          :heading="t('scope.recent')"
        >
          <CommandItem
            v-for="project in recentProjects"
            :key="project.id"
            :value="`recent:${project.id}`"
            class="gap-3 max-sm:min-h-10"
            @select="go(() => scope.selectProject(project.id))"
          >
            <Icon
              name="lucide:history"
              class="text-muted in-data-highlighted:text-accent-foreground"
              aria-hidden="true"
            />
            <span class="min-w-0 flex-1 truncate">{{ project.name }}</span>
            <span
              class="max-w-[45%] shrink-0 truncate text-xs text-muted in-data-highlighted:text-accent-foreground"
            >
              {{ project.clientName }}
            </span>
          </CommandItem>
        </CommandGroup>

        <p
          v-if="cappedProjects.clients.length === 0"
          class="px-4 py-6 text-center text-sm text-muted"
        >
          {{
            projectTerm.trim() !== ''
              ? t('scope.noMatch', { term: projectTerm.trim() })
              : scope.client.value
                ? t('scope.noProjects')
                : t('scope.nothing')
          }}
        </p>
        <CommandGroup
          v-for="client in cappedProjects.clients"
          :key="client.id"
          :heading="client.name"
        >
          <CommandItem
            v-for="project in client.projects"
            :key="project.id"
            :value="`project:${project.id}`"
            class="gap-3 max-sm:min-h-10"
            @select="go(() => scope.selectProject(project.id))"
          >
            <span class="min-w-0 flex-1 truncate">{{ project.name }}</span>
            <span
              v-if="project.domains[0]"
              class="max-w-[50%] shrink truncate text-xs text-muted in-data-highlighted:text-accent-foreground"
            >
              {{ project.domains[0] }}
            </span>
            <Icon
              v-if="project.id === scope.project.value?.id"
              name="lucide:check"
              :aria-label="t('scope.current')"
            />
          </CommandItem>
        </CommandGroup>

        <p
          v-if="cappedProjects.hidden > 0"
          class="px-3 pt-1 pb-3 text-sm text-muted"
        >
          {{ t('scope.more', { count: cappedProjects.hidden }) }}
        </p>

        <CommandGroup
          v-if="
            projectTerm.trim() === '' &&
            scope.canCreateProject.value &&
            scope.clients.value.length > 0
          "
          class="sticky bottom-0 border-t border-border bg-popover"
        >
          <CommandItem
            value="create:project"
            class="gap-3 max-sm:min-h-10"
            @select="create('project')"
          >
            <Icon
              name="lucide:plus"
              class="text-muted in-data-highlighted:text-accent-foreground"
              aria-hidden="true"
            />
            {{ t('projects.create') }}
          </CommandItem>
        </CommandGroup>
      </AppScopeStep>
    </div>
  </nav>

  <CreateProjectDialog
    v-if="scope.canCreateProject.value"
    v-model:open="creatingProject"
    :for-client="scope.client.value?.id"
  />
  <ClientDialog
    v-if="scope.canCreateClient.value"
    v-model:open="creatingClient"
    :client="null"
  />
</template>
