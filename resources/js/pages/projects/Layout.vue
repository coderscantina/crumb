<script setup lang="ts">
import { Button } from '~/components/ui/button'
import { EmptyState } from '~/components/ui/empty-state'
import { Skeleton } from '~/components/ui/skeleton'
import { usePageMeta } from '~/composables/usePageMeta'
import { useRecentProjects } from '~/composables/useRecentProjects'
import { projectSectionLabelKey, projectSectionOfRoute } from '~/lib/project-sections'
import { useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * One project, as a place: it loads the project once and hands it to the
 * section the URL names. The sections themselves are declared in
 * `lib/project-sections.ts`; the sidebar lists them while this is mounted.
 */
const { t } = useI18n()
const route = useRoute()
const recent = useRecentProjects()

const id = computed(() => String(route.params.id))
const query = useReactiveQuery('projects.show', () => ({ projectId: id.value }))

/** Never another project's data under this URL while the next one loads. */
const project = computed(() => (query.data.value?.id === id.value ? query.data.value : null))
const section = computed(() => projectSectionOfRoute(route.name))

/** A project that is gone, or was never this person's to open, reads the same. */
const missing = computed(() => {
  const status = (query.error.value as { status?: number } | null)?.status
  return status === 403 || status === 404
})

watch(
  () => project.value?.id,
  (opened) => opened && recent.remember(opened),
  { immediate: true }
)

usePageMeta(() => {
  const label = section.value ? t(projectSectionLabelKey(section.value.name)) : t('projects.title')
  const name = project.value?.name

  return {
    title: label,
    tabTitle: name ? `${label} · ${name}` : label,
    // The scope selector already names the project; the row adds where it runs.
    description: project.value?.domains.join(', ') || undefined,
  }
})
</script>

<template>
  <EmptyState
    v-if="query.isError.value && !project"
    :icon="missing ? 'lucide:map-pin-off' : 'lucide:triangle-alert'"
    :tone="missing ? 'empty' : 'error'"
    :title="missing ? t('projects.missing.title') : t('projects.loadError.title')"
    :description="missing ? t('projects.missing.description') : t('projects.loadError.description')"
    class="mx-auto max-w-xl"
  >
    <Button
      v-if="!missing"
      variant="accent"
      @click="query.refetch()"
    >
      {{ t('errorBoundary.retry') }}
    </Button>
    <Button as-child>
      <RouterLink :to="{ name: 'projects' }">{{ t('projects.missing.back') }}</RouterLink>
    </Button>
  </EmptyState>

  <div
    v-else-if="!project"
    class="grid gap-3"
    aria-busy="true"
  >
    <Skeleton class="h-32 rounded-panel" />
    <Skeleton class="h-48 rounded-panel" />
  </div>

  <RouterView
    v-else
    v-slot="{ Component }"
  >
    <div
      :key="`${project.id}:${String(route.name)}`"
      class="page-enter"
    >
      <component
        :is="Component"
        :project="project"
      />
    </div>
  </RouterView>
</template>
