<script setup lang="ts">
import { ListboxFilter } from 'reka-ui'

import ClientDialog from '~/components/clients/ClientDialog.vue'
import Icon from '~/components/Icon.vue'
import CreateProjectDialog from '~/components/projects/CreateProjectDialog.vue'
import { Button } from '~/components/ui/button'
import { Command, CommandGroup, CommandItem, CommandList } from '~/components/ui/command'
import { Popover, PopoverContent, PopoverTrigger } from '~/components/ui/popover'
import { Skeleton } from '~/components/ui/skeleton'
import { useAuth } from '~/composables/useAuth'
import { useScope } from '~/composables/useScope'
import { capScopeTree, filterScopeTree } from '~/lib/scope'
import { useI18n } from '~/plugins/i18n'

/**
 * Where you are and where you can go, in one control: the team, then its
 * clients, then their projects. Type to filter, arrows to move, Enter to go,
 * Escape to close. A client's person sees their own client and its projects.
 * The URL holds the selection, so this only navigates.
 */
const { t } = useI18n()
const auth = useAuth()
const scope = useScope()

const open = ref(false)
const term = ref('')

watch(open, (value) => {
  if (!value) term.value = ''
})

const searching = computed(() => term.value.trim() !== '')
/** Rows of clients and projects drawn at once. Search reaches the rest. */
const ROWS = 60
const matching = computed(() => filterScopeTree(scope.clients.value, term.value))
const capped = computed(() => capScopeTree(matching.value, ROWS))
const clients = computed(() => capped.value.clients)
const teams = computed(() => {
  const needle = term.value.trim().toLocaleLowerCase()
  return scope.teams.value.filter((team) => team.name.toLocaleLowerCase().includes(needle))
})
const empty = computed(() => clients.value.length === 0 && teams.value.length === 0)

const initial = (name: string | undefined) => name?.trim().charAt(0).toUpperCase() || '?'

/** The trail on the trigger. Only the last part is sure to fit, so it is the one that stays. */
const trail = computed(() => {
  const parts = [{ key: 'team', label: scope.team.value?.name ?? t('scope.noTeam') }]
  if (scope.client.value) parts.push({ key: 'client', label: scope.client.value.name })
  if (scope.project.value) parts.push({ key: 'project', label: scope.project.value.name })
  return parts
})

/** A project is open but its name has not arrived: hold its place instead of jumping. */
const resolving = computed(
  () => scope.projectId.value !== null && scope.project.value === null && scope.loading.value
)

const go = (action: () => unknown) => {
  open.value = false
  void action()
}

const create = (kind: 'project' | 'client') => {
  open.value = false
  scope.creating.value = kind
}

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
  <!-- The condition sits on the popover, not on the button: the trigger has
       to be the button from its first render, or closing has nothing to
       return focus to. -->
  <Popover
    v-if="auth.ready.value && scope.team.value"
    v-model:open="open"
  >
    <PopoverTrigger as-child>
      <button
        type="button"
        class="flex h-shell-control max-w-full min-w-0 cursor-pointer items-center gap-2 rounded-control bg-fill pr-2 pl-1.5 text-sm transition-colors duration-200 ease-butter select-none hover:bg-fill-strong focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring data-[state=open]:bg-fill-strong"
        :aria-label="t('scope.trigger', { scope: trail.map((part) => part.label).join(', ') })"
      >
        <span
          class="grid size-6 shrink-0 place-items-center rounded-md bg-accent text-xs font-bold text-accent-foreground"
          aria-hidden="true"
        >
          {{ initial(scope.team.value.name) }}
        </span>
        <span class="flex min-w-0 items-center gap-1.5">
          <template
            v-for="(part, index) in trail"
            :key="part.key"
          >
            <span
              v-if="index > 0"
              class="shrink-0 text-muted/60"
              :class="index === 1 ? 'hidden @2xl:inline' : 'hidden @lg:inline'"
              aria-hidden="true"
            >
              /
            </span>
            <span
              class="truncate"
              :class="[
                index === trail.length - 1
                  ? 'font-medium text-primary'
                  : [
                      'shrink-[2] text-muted',
                      part.key === 'team' ? 'hidden @2xl:inline' : 'hidden @lg:inline',
                    ],
              ]"
            >
              {{ part.label }}
            </span>
          </template>
          <Skeleton
            v-if="resolving"
            class="h-4 w-24"
          />
        </span>
        <Icon
          name="lucide:chevrons-up-down"
          size="14"
          class="shrink-0 text-muted"
          aria-hidden="true"
        />
      </button>
    </PopoverTrigger>

    <PopoverContent
      align="start"
      :side-offset="6"
      class="max-h-none w-[min(26rem,calc(100vw-1.5rem))] overflow-hidden p-0"
    >
      <Command>
        <div class="flex items-center gap-2 border-b border-border px-3">
          <Icon
            name="lucide:search"
            class="shrink-0 text-muted"
            aria-hidden="true"
          />
          <ListboxFilter
            v-model="term"
            auto-focus
            type="search"
            autocomplete="off"
            spellcheck="false"
            class="h-11 w-full bg-transparent text-sm outline-none placeholder:text-muted [&::-webkit-search-cancel-button]:hidden"
            :placeholder="t('scope.placeholder')"
            :aria-label="t('scope.placeholder')"
          />
        </div>

        <CommandList
          class="max-h-[min(26rem,calc(var(--reka-popover-content-available-height,100vh)-4rem))] scroll-pt-1 scroll-pb-24"
        >
          <div
            v-if="scope.loading.value"
            class="grid gap-1 p-2"
            aria-busy="true"
          >
            <Skeleton
              v-for="n in 4"
              :key="n"
              class="h-8 w-full"
            />
          </div>

          <div
            v-else-if="scope.failed.value"
            class="grid justify-items-center gap-3 px-4 py-6 text-center"
          >
            <p class="text-sm text-muted">{{ t('scope.failed') }}</p>
            <Button
              size="sm"
              @click="scope.retry()"
            >
              {{ t('errorBoundary.retry') }}
            </Button>
          </div>

          <template v-else>
            <p
              v-if="searching && empty"
              class="px-4 py-6 text-center text-sm text-muted"
            >
              {{ t('scope.noMatch', { term: term.trim() }) }}
            </p>

            <CommandGroup
              v-if="!searching && scope.recentProjects.value.length > 0"
              :heading="t('scope.recent')"
            >
              <CommandItem
                v-for="project in scope.recentProjects.value"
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

            <CommandGroup
              v-if="teams.length > 0"
              :heading="t('scope.team')"
            >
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
                <span
                  v-if="team.id !== scope.team.value?.id"
                  class="shrink-0 text-xs text-muted in-data-highlighted:text-accent-foreground"
                >
                  {{ t('scope.switch') }}
                </span>
                <Icon
                  v-else-if="!scope.client.value"
                  name="lucide:check"
                  :aria-label="t('scope.current')"
                />
              </CommandItem>
            </CommandGroup>

            <CommandGroup
              v-if="clients.length > 0"
              :heading="t('scope.clients')"
            >
              <template
                v-for="client in clients"
                :key="client.id"
              >
                <CommandItem
                  v-if="client.matched"
                  :value="`client:${client.id}`"
                  class="gap-3 max-sm:min-h-10"
                  @select="go(() => scope.selectClient(client.id))"
                >
                  <Icon
                    name="lucide:building-2"
                    class="text-muted in-data-highlighted:text-accent-foreground"
                    aria-hidden="true"
                  />
                  <span class="min-w-0 flex-1 truncate font-medium">{{ client.name }}</span>
                  <Icon
                    v-if="client.id === scope.client.value?.id && !scope.project.value"
                    name="lucide:check"
                    :aria-label="t('scope.current')"
                  />
                  <span
                    v-else-if="client.projects.length === 0"
                    class="shrink-0 text-xs text-muted in-data-highlighted:text-accent-foreground"
                  >
                    {{ t('scope.noProjects') }}
                  </span>
                </CommandItem>
                <!-- Only there to say whose the hits below are: not an
                     option, so Enter goes straight to the first hit. -->
                <div
                  v-else
                  class="flex items-center gap-3 px-2 py-1.5 text-sm text-muted"
                >
                  <Icon
                    name="lucide:building-2"
                    aria-hidden="true"
                  />
                  <span class="min-w-0 flex-1 truncate">{{ client.name }}</span>
                </div>
                <CommandItem
                  v-for="project in client.projects"
                  :key="project.id"
                  :value="`project:${project.id}`"
                  class="gap-3 pl-9 max-sm:min-h-10"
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
                    v-if="project.id === scope.projectId.value"
                    name="lucide:check"
                    :aria-label="t('scope.current')"
                  />
                </CommandItem>
              </template>
            </CommandGroup>

            <p
              v-else-if="!searching"
              class="px-4 py-5 text-center text-sm text-muted"
            >
              {{ scope.canCreateClient.value ? t('scope.noClients') : t('scope.nothing') }}
            </p>

            <p
              v-if="capped.hidden > 0"
              class="px-3 pt-1 pb-3 text-sm text-muted"
            >
              {{ t('scope.more', { count: capped.hidden }) }}
            </p>

            <CommandGroup
              v-if="!searching && (scope.canCreateProject.value || scope.canCreateClient.value)"
              class="sticky bottom-0 border-t border-border bg-popover"
            >
              <CommandItem
                v-if="scope.canCreateProject.value && scope.clients.value.length > 0"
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
              <CommandItem
                v-if="scope.canCreateClient.value"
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
          </template>
        </CommandList>
      </Command>
    </PopoverContent>
  </Popover>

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
