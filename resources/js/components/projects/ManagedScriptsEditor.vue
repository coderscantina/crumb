<script setup lang="ts">
import PageActions from '~/components/app/PageActions.vue'
import Icon from '~/components/Icon.vue'
import AddServiceDialog from '~/components/projects/AddServiceDialog.vue'
import ManagedScriptDialog from '~/components/projects/ManagedScriptDialog.vue'
import SectionError from '~/components/projects/SectionError.vue'
import ServiceLogo from '~/components/projects/ServiceLogo.vue'
import { Button } from '~/components/ui/button'
import { EmptyState } from '~/components/ui/empty-state'
import { Skeleton } from '~/components/ui/skeleton'
import { SimpleTooltip } from '~/components/ui/tooltip'
import { useConfirm } from '~/composables/useConfirm'
import { useProjectAccess } from '~/composables/useProjectAccess'
import { projectRoute } from '~/lib/project-routes'
import { useReactiveMutation, useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * The tags crumb hosts for the project. Each is a template for a common
 * service with the project's own IDs; the banner loads it on the site once
 * the service's category is accepted, so the site carries only the crumb
 * snippet. Adding one uses the same catalogue dialog as the Services
 * section, narrowed to what crumb can load.
 */
const props = defineProps<{ project: App.Data.ProjectData }>()

const { t } = useI18n()
const { confirm } = useConfirm()
const access = useProjectAccess(() => props.project)

const scripts = useReactiveQuery('managedScripts.list', () => ({ projectId: props.project.id }))
const templates = useReactiveQuery('managedScripts.templates')
const services = useReactiveQuery('projects.services', () => ({ projectId: props.project.id }))

const rows = computed(() =>
  (scripts.data.value ?? []).map((script) => {
    const template = templates.data.value?.find((entry) => entry.key === script.template)
    const service = services.data.value?.services.find((entry) => entry.id === script.serviceId)
    const category = services.data.value?.categories.find(
      (entry) => entry.id === service?.categoryId
    )

    return {
      script,
      name: template?.name ?? script.template,
      logoKey: template?.service ?? service?.catalogKey ?? null,
      // A template the catalogue no longer ships is not published.
      missing: templates.data.value !== undefined && template === undefined,
      category: category ? (category.name ?? t(`projects.categories.${category.key}`)) : '',
      necessary: category?.key === 'necessary',
      parameters: (template?.parameters ?? []).map((parameter) => ({
        label: parameter.label,
        value: script.parameters[parameter.key] ?? '',
      })),
    }
  })
)

const adding = ref(false)
const editing = ref<App.Data.ManagedScriptData | null>(null)
const open = ref(false)

const edit = (script: App.Data.ManagedScriptData) => {
  editing.value = script
  open.value = true
}

const remove = useReactiveMutation('managedScripts.delete')

const destroy = async (script: App.Data.ManagedScriptData, name: string) => {
  if (
    await confirm({
      title: t('projects.scripts.deleteTitle'),
      message: t('projects.scripts.deleteConfirm', { script: name }),
      confirmLabel: t('actions.remove'),
      variant: 'destructive',
    })
  ) {
    remove.mutate({ id: script.id })
  }
}
</script>

<template>
  <div class="grid gap-3">
    <PageActions v-if="access.canEdit.value">
      <Button
        variant="primary"
        data-add-script
        @click="adding = true"
      >
        <Icon name="lucide:plus" />
        {{ t('projects.scripts.add') }}
      </Button>
    </PageActions>

    <div
      v-if="scripts.isPending.value"
      class="grid gap-3"
      aria-busy="true"
    >
      <Skeleton class="h-40 rounded-panel" />
    </div>

    <SectionError
      v-else-if="scripts.isError.value && !scripts.data.value"
      :title="t('projects.scripts.loadError')"
      @retry="scripts.refetch()"
    />

    <EmptyState
      v-else-if="rows.length === 0"
      icon="lucide:file-code-2"
      :title="t('projects.scripts.empty.title')"
      :description="
        access.canEdit.value
          ? `${t('projects.scripts.intro')} ${t('projects.scripts.empty.action')}`
          : t('projects.scripts.intro')
      "
      data-empty
    />

    <template v-else>
      <p class="max-w-3xl text-pretty text-muted">
        {{ t('projects.scripts.intro') }}
        <RouterLink
          :to="projectRoute(project.id, 'services')"
          class="font-medium text-primary underline underline-offset-4"
          >{{ t('projects.scripts.toServices') }}</RouterLink
        >
      </p>
      <ul
        class="divide-y divide-border/60 overflow-hidden rounded-panel border border-panel-border bg-panel"
      >
        <li
          v-for="row in rows"
          :key="row.script.id"
          class="flex items-start justify-between gap-x-4 gap-y-1 py-3 pr-3 pl-4.5"
          :data-script="row.script.template"
        >
          <div class="flex min-w-0 items-start gap-3">
            <ServiceLogo
              :logo-key="row.logoKey"
              :name="row.name"
            />
            <div class="grid min-w-0 gap-1">
              <p class="truncate font-medium text-primary">{{ row.name }}</p>
              <p
                v-if="row.missing"
                class="text-sm text-destructive"
              >
                {{ t('projects.scripts.missing') }}
              </p>
              <p
                v-else
                class="text-sm text-muted"
              >
                {{
                  row.necessary
                    ? t('projects.scripts.loadsAlways')
                    : t('projects.scripts.loadsAfter', { category: row.category })
                }}
              </p>
              <p
                v-for="parameter in row.parameters"
                :key="parameter.label"
                class="text-sm text-muted"
              >
                {{ parameter.label }}
                <code class="ml-1 font-mono text-sm break-all text-primary select-text">{{
                  parameter.value
                }}</code>
              </p>
            </div>
          </div>
          <div
            v-if="access.canEdit.value"
            class="flex shrink-0 gap-1"
          >
            <SimpleTooltip
              v-if="row.parameters.length > 0"
              :tooltip="t('projects.scripts.editTitle')"
            >
              <Button
                variant="ghost"
                size="toolbar"
                :aria-label="`${t('projects.scripts.editTitle')}: ${row.name}`"
                @click="edit(row.script)"
              >
                <Icon name="lucide:pencil" />
              </Button>
            </SimpleTooltip>
            <SimpleTooltip :tooltip="t('actions.remove')">
              <Button
                variant="ghost"
                size="toolbar"
                :aria-label="`${t('actions.remove')}: ${row.name}`"
                @click="destroy(row.script, row.name)"
              >
                <Icon name="lucide:trash-2" />
              </Button>
            </SimpleTooltip>
          </div>
        </li>
      </ul>
    </template>

    <AddServiceDialog
      v-model:open="adding"
      :project="project"
      managed-only
    />
    <ManagedScriptDialog
      v-model:open="open"
      :templates="templates.data.value ?? []"
      :script="editing"
    />
  </div>
</template>
