<script setup lang="ts">
import PageActions from '~/components/app/PageActions.vue'
import EnvironmentBar from '~/components/projects/EnvironmentBar.vue'
import EnvironmentSwitch from '~/components/projects/EnvironmentSwitch.vue'
import PublishButton from '~/components/projects/PublishButton.vue'
import PublishDialog from '~/components/projects/PublishDialog.vue'
import { Button } from '~/components/ui/button'
import { EmptyState } from '~/components/ui/empty-state'
import { Skeleton } from '~/components/ui/skeleton'
import { usePageMeta } from '~/composables/usePageMeta'
import { usePublishDialog } from '~/composables/usePublishDialog'
import { useRecentProjects } from '~/composables/useRecentProjects'
import {
  PROJECT_INDEX_SECTION,
  projectSectionLabelKey,
  projectSectionOfRoute,
} from '~/lib/project-sections'
import { useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * One project, as a place: it loads the project once and hands it to the
 * section the URL names. The sections themselves are declared in
 * `lib/project-sections.ts`; the sidebar lists them while this is mounted.
 * Every section but the overview, which has the publish state itself, gets
 * the way to the publish review in its title row. The environment switch sits
 * there on every section, and a test environment shows its bar above the
 * section (0026).
 */
const { t } = useI18n()
const route = useRoute()
const recent = useRecentProjects()
const publishing = usePublishDialog()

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
  () => project.value?.parentId ?? project.value?.id,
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
      variant="default"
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

  <template v-else>
    <PageActions>
      <div class="order-first flex">
        <EnvironmentSwitch :project="project" />
      </div>
      <PublishButton
        v-if="section?.name !== PROJECT_INDEX_SECTION"
        :project="project"
        class="order-last"
      />
    </PageActions>
    <EnvironmentBar
      v-if="project.parentId"
      :key="project.id"
      :project="project"
    />
    <RouterView v-slot="{ Component }">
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
    <PublishDialog
      v-model:open="publishing.open.value"
      :project="project"
    />
  </template>
</template>
