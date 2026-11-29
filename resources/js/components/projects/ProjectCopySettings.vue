<script setup lang="ts">
import SettingsSection from '~/components/account/SettingsSection.vue'
import { Button } from '~/components/ui/button'
import { Checkbox } from '~/components/ui/checkbox'
import { SelectField } from '~/components/ui/form'
import { useConfirm } from '~/composables/useConfirm'
import { useReactiveMutation, useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * The team template switch and replacing groups of this project's settings
 * with another project's of the team. For the agency's people with edit
 * rights only.
 */
const props = defineProps<{ project: App.Data.ProjectData }>()

const GROUPS = [
  'theme',
  'services',
  'scripts',
  'policy',
  'texts',
  'locales',
  'tcf',
  'links',
] as const satisfies readonly App.Enums.ProjectCopyGroup[]
/** Picked only by hand: the links are usually the site's own. */
const PICKED = GROUPS.filter((group) => group !== 'links')
/** The groups that hold what visitors are asked about. */
const SCOPE: App.Enums.ProjectCopyGroup[] = ['services', 'scripts']

const { t } = useI18n()
const { confirm } = useConfirm()
const projects = useReactiveQuery('projects.list', { clientId: null })

const others = computed(() =>
  (projects.data.value ?? [])
    .filter((project) => project.id !== props.project.id)
    .map((project) => ({ value: project.id, label: `${project.name} (${project.clientName})` }))
)

const sourceId = ref<string>()
const groups = ref<App.Enums.ProjectCopyGroup[]>([...PICKED])

const toggleGroup = (group: App.Enums.ProjectCopyGroup, on: boolean | 'indeterminate') => {
  groups.value =
    on === true
      ? GROUPS.filter((key) => key === group || groups.value.includes(key))
      : groups.value.filter((key) => key !== group)
}

const template = useReactiveMutation('projects.setTemplate')
const copy = useReactiveMutation('projects.copySettings', {
  onSuccess: () => {
    sourceId.value = undefined
  },
})

const run = async () => {
  const source = others.value.find((option) => option.value === sourceId.value)
  if (!source) return
  const message = [
    t('projects.settings.copyConfirm', {
      project: props.project.name,
      groups: groups.value.map((key) => t(`projects.copy.groups.${key}`)).join(', '),
    }),
    groups.value.some((key) => SCOPE.includes(key)) ? t('projects.settings.copyScope') : '',
  ]
    .filter(Boolean)
    .join(' ')
  const confirmed = await confirm({
    title: t('projects.settings.copyTitle', { source: source.label }),
    message,
    confirmLabel: t('projects.settings.copyAction'),
  })
  if (confirmed) copy.mutate({ id: props.project.id, sourceId: source.value, groups: groups.value })
}
</script>

<template>
  <SettingsSection
    :title="t('projects.settings.template')"
    :description="t('projects.settings.templateHint')"
  >
    <label class="flex items-center gap-2 text-sm">
      <Checkbox
        :model-value="project.isTemplate"
        :disabled="template.isPending.value"
        @update:model-value="(on) => template.mutate({ id: project.id, template: on === true })"
      />
      {{ t('projects.settings.useAsTemplate') }}
    </label>
  </SettingsSection>

  <SettingsSection
    :title="t('projects.settings.copy')"
    :description="t('projects.settings.copyHint')"
  >
    <SelectField
      id="copy-source"
      v-model="sourceId"
      name="sourceId"
      :label="t('projects.settings.copySource')"
      :options="others"
      :empty-text="t('projects.settings.copyNoProjects')"
    />
    <fieldset class="grid gap-2">
      <legend class="mb-2 text-sm font-medium">{{ t('projects.settings.copyGroups') }}</legend>
      <div class="flex flex-wrap gap-x-5 gap-y-2">
        <label
          v-for="group in GROUPS"
          :key="group"
          class="flex items-center gap-2 text-sm"
        >
          <Checkbox
            :model-value="groups.includes(group)"
            :data-copy="group"
            @update:model-value="(on) => toggleGroup(group, on)"
          />
          {{ t(`projects.copy.groups.${group}`) }}
        </label>
      </div>
    </fieldset>
    <Button
      type="button"
      class="justify-self-start"
      :disabled="!sourceId || groups.length === 0"
      :loading="copy.isPending.value"
      @click="run"
    >
      {{ t('projects.settings.copy') }}
    </Button>
  </SettingsSection>
</template>
