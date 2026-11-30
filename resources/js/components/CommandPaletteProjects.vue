<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import { CommandGroup, CommandItem } from '~/components/ui/command'
import { useCommand } from '~/components/ui/command/context'
import { useScope } from '~/composables/useScope'
import { findScopeProjects } from '~/lib/scope'
import { useI18n } from '~/plugins/i18n'

/**
 * The palette's projects: the ones opened last while nothing is typed, then
 * whatever the term finds by name, client or domain. A team may have a
 * thousand projects; the palette never draws more than a screenful of them.
 */
const emit = defineEmits<{ select: [projectId: string] }>()

const IDLE = 5
const FOUND = 20

const { t } = useI18n()
const scope = useScope()
const { filterState } = useCommand()

const projects = computed(() => {
  const others = scope.projects.value.filter((project) => project.id !== scope.project.value?.id)
  if (filterState.search.trim() !== '') return findScopeProjects(others, filterState.search, FOUND)

  const recent = scope.recentProjects.value
  const rest = others.filter((project) => !recent.some((entry) => entry.id === project.id))
  return [...recent, ...rest].slice(0, IDLE)
})
</script>

<template>
  <CommandGroup
    v-if="projects.length > 0"
    :heading="t('commandPalette.projects')"
  >
    <CommandItem
      v-for="project in projects"
      :key="project.id"
      :value="`project ${project.id}`"
      @select="emit('select', project.id)"
    >
      <Icon name="lucide:panel-bottom" />
      <span class="max-w-[65%] shrink-0 truncate">{{ project.name }}</span>
      <span
        class="ml-auto min-w-0 shrink truncate pl-3 text-sm text-muted in-data-highlighted:text-accent-foreground"
      >
        {{ [project.clientName, project.domains[0]].filter(Boolean).join(' · ') }}
      </span>
    </CommandItem>
  </CommandGroup>
</template>
