<script setup lang="ts">
import SettingsSection from '~/components/account/SettingsSection.vue'
import { Button } from '~/components/ui/button'
import { Checkbox } from '~/components/ui/checkbox'
import { SelectField } from '~/components/ui/form'
import { useConfirm } from '~/composables/useConfirm'
import { useReactiveMutation, useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * The team template switch and copying sections of another project's
 * settings onto this one. For the agency's people with edit rights only.
 */
const props = defineProps<{ project: App.Data.ProjectData }>()

const SECTIONS: App.Enums.ProjectSection[] = [
  'services',
  'texts',
  'theme',
  'policy',
  'tcf',
  'locales',
  'links',
]
const SCOPE: App.Enums.ProjectSection[] = ['services', 'tcf']

const { t } = useI18n()
const { confirm } = useConfirm()
const projects = useReactiveQuery('projects.list', { clientId: null })

const others = computed(() =>
  (projects.data.value ?? [])
    .filter((project) => project.id !== props.project.id)
    .map((project) => ({ value: project.id, label: project.name }))
)

const sourceId = ref<string>()
const sections = ref<App.Enums.ProjectSection[]>(SECTIONS.filter((key) => key !== 'links'))

const toggleSection = (section: App.Enums.ProjectSection, on: boolean | 'indeterminate') => {
  sections.value =
    on === true
      ? SECTIONS.filter((key) => key === section || sections.value.includes(key))
      : sections.value.filter((key) => key !== section)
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
      sections: sections.value.map((key) => t(`projects.sections.${key}`)).join(', '),
    }),
    sections.value.some((key) => SCOPE.includes(key)) ? t('projects.settings.copyScope') : '',
  ]
    .filter(Boolean)
    .join(' ')
  const confirmed = await confirm({
    title: t('projects.settings.copyTitle', { source: source.label }),
    message,
    confirmLabel: t('projects.settings.copyAction'),
  })
  if (confirmed)
    copy.mutate({ id: props.project.id, sourceId: source.value, sections: sections.value })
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
      <legend class="mb-2 text-sm font-medium">{{ t('projects.settings.copySections') }}</legend>
      <div class="flex flex-wrap gap-x-5 gap-y-2">
        <label
          v-for="section in SECTIONS"
          :key="section"
          class="flex items-center gap-2 text-sm"
        >
          <Checkbox
            :model-value="sections.includes(section)"
            @update:model-value="(on) => toggleSection(section, on)"
          />
          {{ t(`projects.sections.${section}`) }}
        </label>
      </div>
    </fieldset>
    <Button
      type="button"
      class="justify-self-start"
      :disabled="!sourceId || sections.length === 0"
      :loading="copy.isPending.value"
      @click="run"
    >
      {{ t('projects.settings.copy') }}
    </Button>
  </SettingsSection>
</template>
