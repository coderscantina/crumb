<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import CategoryDialog from '~/components/projects/CategoryDialog.vue'
import ServiceDialog from '~/components/projects/ServiceDialog.vue'
import ServiceLogo from '~/components/projects/ServiceLogo.vue'
import { Badge } from '~/components/ui/badge'
import { Button } from '~/components/ui/button'
import { Skeleton } from '~/components/ui/skeleton'
import { SimpleTooltip } from '~/components/ui/tooltip'
import { useConfirm } from '~/composables/useConfirm'
import { useProjectAccess } from '~/composables/useProjectAccess'
import { useReactiveMutation, useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * The project's categories in banner order, each with its services. Adding
 * a service or a category asks visitors again on the next publish; the
 * publish panel says so.
 */
const props = defineProps<{ project: App.Data.ProjectData }>()

const { t } = useI18n()
const { confirm } = useConfirm()
const access = useProjectAccess(() => props.project)

const data = useReactiveQuery('projects.services', () => ({ projectId: props.project.id }))
const categories = computed(() => data.data.value?.categories ?? [])
const groups = computed(() =>
  categories.value.map((category) => ({
    category,
    services: (data.data.value?.services ?? []).filter(
      (service) => service.categoryId === category.id
    ),
  }))
)

const service = ref<App.Data.ServiceData | null>(null)
const serviceOpen = ref(false)
const category = ref<App.Data.CategoryData | null>(null)
const categoryOpen = ref(false)

const removeService = useReactiveMutation('services.delete')
const removeCategory = useReactiveMutation('categories.delete')

const editService = (row: App.Data.ServiceData | null) => {
  service.value = row
  serviceOpen.value = true
}
const editCategory = (row: App.Data.CategoryData | null) => {
  category.value = row
  categoryOpen.value = true
}

const destroyService = async (row: App.Data.ServiceData) => {
  if (
    await confirm({
      title: t('projects.services.deleteTitle'),
      message: t('projects.services.deleteConfirm', { service: row.name }),
      confirmLabel: t('actions.remove'),
      variant: 'destructive',
    })
  ) {
    removeService.mutate({ id: row.id })
  }
}

const categoryName = (row: App.Data.CategoryData) => row.name ?? t(`projects.categories.${row.key}`)
</script>

<template>
  <div class="grid gap-5">
    <div
      v-if="access.canEdit.value"
      class="flex flex-wrap justify-end gap-2"
    >
      <Button
        variant="default"
        @click="editCategory(null)"
      >
        <Icon name="lucide:folder-plus" />
        {{ t('projects.categories.add') }}
      </Button>
      <Button
        variant="accent"
        @click="editService(null)"
      >
        <Icon name="lucide:plus" />
        {{ t('projects.services.add') }}
      </Button>
    </div>

    <div
      v-if="data.isPending.value"
      class="grid gap-3"
    >
      <Skeleton class="h-24 rounded-panel" />
      <Skeleton class="h-24 rounded-panel" />
    </div>

    <section
      v-for="{ category: group, services } in groups"
      v-else
      :key="group.id"
      class="overflow-hidden rounded-panel border border-panel-border bg-panel"
    >
      <header
        class="flex flex-wrap items-center justify-between gap-2 border-b border-border px-4 py-2.5"
      >
        <div class="flex min-w-0 items-center gap-2">
          <h3 class="text-sm font-semibold text-primary">{{ categoryName(group) }}</h3>
          <code class="font-mono text-xs text-muted">{{ group.key }}</code>
          <Badge
            v-if="group.preselected && group.key !== 'necessary'"
            size="sm"
          >
            {{ t('projects.categories.preselected') }}
          </Badge>
        </div>
        <div
          v-if="access.canEdit.value"
          class="flex gap-1"
        >
          <SimpleTooltip
            v-if="group.key !== 'necessary'"
            :tooltip="t('projects.categories.editTitle')"
          >
            <Button
              variant="ghost"
              size="toolbar"
              :aria-label="t('projects.categories.editTitle')"
              @click="editCategory(group)"
            >
              <Icon name="lucide:pencil" />
            </Button>
          </SimpleTooltip>
          <SimpleTooltip
            v-if="group.key !== 'necessary'"
            :tooltip="t('actions.remove')"
          >
            <Button
              variant="ghost"
              size="toolbar"
              :aria-label="t('actions.remove')"
              :disabled="services.length > 0"
              @click="removeCategory.mutate({ id: group.id })"
            >
              <Icon name="lucide:trash-2" />
            </Button>
          </SimpleTooltip>
        </div>
      </header>

      <p
        v-if="services.length === 0"
        class="px-4 py-3 text-sm text-muted"
      >
        {{ t('projects.services.none') }}
      </p>
      <ul
        v-else
        class="divide-y divide-border/60"
      >
        <li
          v-for="row in services"
          :key="row.id"
          class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-4 py-2.5"
        >
          <div class="flex min-w-0 items-center gap-3">
            <ServiceLogo
              :logo-key="row.catalogKey ?? row.key"
              :name="row.name"
            />
            <div class="grid min-w-0 gap-0.5">
              <p class="flex min-w-0 items-center gap-2">
                <span class="truncate font-medium text-primary">{{ row.name }}</span>
                <code class="font-mono text-xs text-muted">{{ row.key }}</code>
              </p>
              <p class="truncate text-sm text-muted">
                {{ row.vendor }} ·
                {{ t('projects.services.hostCount', { count: row.hosts.length }) }},
                {{ t('projects.services.cookieCount', { count: row.cookies.length }) }}
              </p>
            </div>
          </div>
          <div
            v-if="access.canEdit.value"
            class="flex gap-1"
          >
            <SimpleTooltip :tooltip="t('projects.services.editTitle')">
              <Button
                variant="ghost"
                size="toolbar"
                :aria-label="t('projects.services.editTitle')"
                @click="editService(row)"
              >
                <Icon name="lucide:pencil" />
              </Button>
            </SimpleTooltip>
            <SimpleTooltip :tooltip="t('actions.remove')">
              <Button
                variant="ghost"
                size="toolbar"
                class="text-destructive-foreground"
                :aria-label="t('actions.remove')"
                @click="destroyService(row)"
              >
                <Icon name="lucide:trash-2" />
              </Button>
            </SimpleTooltip>
          </div>
        </li>
      </ul>
    </section>

    <ServiceDialog
      v-model:open="serviceOpen"
      :project-id="project.id"
      :categories="categories"
      :service="service"
    />
    <CategoryDialog
      v-model:open="categoryOpen"
      :project-id="project.id"
      :category="category"
    />
  </div>
</template>
