<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import ManagedScriptDialog from '~/components/projects/ManagedScriptDialog.vue'
import { Button } from '~/components/ui/button'
import { Skeleton } from '~/components/ui/skeleton'
import { SimpleTooltip } from '~/components/ui/tooltip'
import { useConfirm } from '~/composables/useConfirm'
import { useProjectAccess } from '~/composables/useProjectAccess'
import { useReactiveMutation, useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * The tags crumb hosts for the project. Each is a template for a common
 * service with the project's own IDs; the banner loads it on the site once
 * the service's category is accepted, so the site carries only the crumb
 * snippet.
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
      service: service?.name ?? '',
      category: category ? (category.name ?? t(`projects.categories.${category.key}`)) : '',
      parameters: (template?.parameters ?? []).map((parameter) => ({
        label: parameter.label,
        value: script.parameters[parameter.key] ?? '',
      })),
    }
  })
)

const editing = ref<App.Data.ManagedScriptData | null>(null)
const open = ref(false)

const edit = (script: App.Data.ManagedScriptData | null) => {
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
  <div class="grid gap-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
      <p class="max-w-2xl text-sm text-muted">{{ t('projects.scripts.intro') }}</p>
      <Button
        v-if="access.canEdit.value"
        variant="accent"
        @click="edit(null)"
      >
        <Icon name="lucide:plus" />
        {{ t('projects.scripts.add') }}
      </Button>
    </div>

    <Skeleton
      v-if="scripts.isPending.value"
      class="h-24 rounded-panel"
    />
    <p
      v-else-if="rows.length === 0"
      class="rounded-panel border border-panel-border bg-panel px-4 py-3 text-sm text-muted"
    >
      {{ t('projects.scripts.none') }}
    </p>
    <ul
      v-else
      class="divide-y divide-border/60 overflow-hidden rounded-panel border border-panel-border bg-panel"
    >
      <li
        v-for="row in rows"
        :key="row.script.id"
        class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-4 py-2.5"
      >
        <div class="grid min-w-0 gap-0.5">
          <p class="truncate font-medium text-primary">{{ row.name }}</p>
          <p class="text-sm text-muted">
            {{ t('projects.scripts.loadsWith', { service: row.service, category: row.category }) }}
          </p>
          <p
            v-for="parameter in row.parameters"
            :key="parameter.label"
            class="text-sm text-muted"
          >
            {{ parameter.label }}:
            <code class="font-mono text-xs break-all text-primary">{{ parameter.value }}</code>
          </p>
        </div>
        <div
          v-if="access.canEdit.value"
          class="flex gap-1"
        >
          <SimpleTooltip
            v-if="row.parameters.length > 0"
            :tooltip="t('projects.scripts.editTitle')"
          >
            <Button
              variant="ghost"
              size="toolbar"
              :aria-label="t('projects.scripts.editTitle')"
              @click="edit(row.script)"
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
              @click="destroy(row.script, row.name)"
            >
              <Icon name="lucide:trash-2" />
            </Button>
          </SimpleTooltip>
        </div>
      </li>
    </ul>

    <ManagedScriptDialog
      v-model:open="open"
      :project-id="project.id"
      :templates="templates.data.value ?? []"
      :script="editing"
    />
  </div>
</template>
