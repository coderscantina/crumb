<script setup lang="ts">
import { type ConflictError, ValidationError } from '@kit/reactive-vue'

import SettingsSection from '~/components/account/SettingsSection.vue'
import FormField from '~/components/FormField.vue'
import ProjectCopySettings from '~/components/projects/ProjectCopySettings.vue'
import { Button } from '~/components/ui/button'
import { Checkbox } from '~/components/ui/checkbox'
import { SelectField } from '~/components/ui/form'
import { Label } from '~/components/ui/label'
import { Textarea } from '~/components/ui/textarea'
import { useConfirm } from '~/composables/useConfirm'
import { useProjectAccess } from '~/composables/useProjectAccess'
import { useUnsavedChanges } from '~/composables/useUnsavedChanges'
import { lines } from '~/lib/lines'
import { useReactiveMutation, useReactiveQuery } from '~/lib/reactive'
import { sameJson } from '~/lib/same-json'
import { useI18n } from '~/plugins/i18n'

/**
 * Name, domains, languages, the two links every banner carries, and how one
 * choice is shared across the domains (decision 0016).
 */
const props = defineProps<{ project: App.Data.ProjectData }>()

const { t } = useI18n()
const router = useRouter()
const { confirm } = useConfirm()
const access = useProjectAccess(() => props.project)
const sources = useReactiveQuery('projects.textSources')

type Settings = {
  name: string
  domains: string
  defaultLocale: string
  locales: string[]
  privacyPolicyUrl: string
  imprintUrl: string
  cookieDomain: string
  linkHandoff: boolean
}

const fromProject = (project: App.Data.ProjectData): Settings => ({
  name: project.name,
  domains: project.domains.join('\n'),
  defaultLocale: project.defaultLocale,
  locales: [...project.locales],
  privacyPolicyUrl: project.privacyPolicyUrl ?? '',
  imprintUrl: project.imprintUrl ?? '',
  cookieDomain: project.cookieDomain ?? '',
  linkHandoff: project.linkHandoff,
})

const settings = ref<Settings>(fromProject(props.project))
const dirty = computed(() => !sameJson(settings.value, fromProject(props.project)))

watch(
  () => props.project,
  (project) => {
    if (!dirty.value) settings.value = fromProject(project)
  },
  { deep: true }
)

const save = useReactiveMutation('projects.update', {
  onConflict: (error: ConflictError<App.Data.ProjectData>) => {
    if (!dirty.value) settings.value = fromProject(error.current)
  },
})
const remove = useReactiveMutation('projects.delete', {
  onSuccess: () => router.push({ name: 'projects' }),
})

const errors = computed(() =>
  save.error.value instanceof ValidationError ? save.error.value.errors : {}
)
const fieldError = (field: string) =>
  errors.value[field]?.[0] ??
  Object.entries(errors.value).find(([key]) => key.startsWith(`${field}.`))?.[1][0]

useUnsavedChanges(() => dirty.value)

const toggleLocale = (locale: string, on: boolean | 'indeterminate') => {
  settings.value.locales =
    on === true
      ? [...settings.value.locales, locale]
      : settings.value.locales.filter((code) => code !== locale)
}

const submit = () =>
  save.mutate({
    id: props.project.id,
    version: props.project.version,
    name: settings.value.name,
    domains: lines(settings.value.domains),
    defaultLocale: settings.value.defaultLocale,
    locales: settings.value.locales,
    privacyPolicyUrl: settings.value.privacyPolicyUrl || null,
    imprintUrl: settings.value.imprintUrl || null,
    cookieDomain: settings.value.cookieDomain.trim().toLowerCase() || null,
    linkHandoff: settings.value.linkHandoff,
  })

const destroy = async () => {
  const confirmed = await confirm({
    title: t('projects.settings.deleteTitle'),
    message: t('projects.settings.deleteConfirm', { project: props.project.name }),
    confirmLabel: t('actions.remove'),
    variant: 'destructive',
  })
  if (confirmed) remove.mutate({ id: props.project.id })
}
</script>

<template>
  <form
    class="grid gap-6"
    @submit.prevent="submit"
  >
    <div class="divide-y divide-border">
      <SettingsSection :title="t('projects.settings.site')">
        <FormField
          id="settings-name"
          v-model="settings.name"
          :label="t('projects.fields.name')"
          :error="fieldError('name')"
          :readonly="!access.canEdit.value"
          required
        />
        <div class="grid gap-1.5">
          <Label for="settings-domains">{{ t('projects.fields.domains') }}</Label>
          <Textarea
            id="settings-domains"
            v-model="settings.domains"
            :rows="3"
            class="font-mono text-sm"
            placeholder="www.example.com"
            :readonly="!access.canEdit.value"
          />
          <p
            v-if="fieldError('domains')"
            class="text-xs text-destructive"
          >
            {{ fieldError('domains') }}
          </p>
        </div>
      </SettingsSection>

      <SettingsSection
        :title="t('projects.settings.languages')"
        :description="t('projects.settings.languagesHint')"
      >
        <div class="flex flex-wrap gap-x-5 gap-y-2">
          <label
            v-for="source in sources.data.value ?? []"
            :key="source.locale"
            class="flex items-center gap-2 text-sm"
          >
            <Checkbox
              :model-value="settings.locales.includes(source.locale)"
              :disabled="!access.canEdit.value"
              @update:model-value="(on) => toggleLocale(source.locale, on)"
            />
            {{ t(`projects.locales.${source.locale}`) }}
          </label>
        </div>
        <SelectField
          id="settings-default-locale"
          v-model="settings.defaultLocale"
          name="defaultLocale"
          :label="t('projects.fields.defaultLocale')"
          :error="fieldError('defaultLocale') ?? fieldError('locales')"
          :disabled="!access.canEdit.value"
          :options="
            settings.locales.map((code) => ({ value: code, label: t(`projects.locales.${code}`) }))
          "
        />
      </SettingsSection>

      <SettingsSection
        :title="t('projects.settings.links')"
        :description="t('projects.settings.linksHint')"
      >
        <FormField
          id="settings-privacy"
          v-model="settings.privacyPolicyUrl"
          type="url"
          :label="t('projects.fields.privacyPolicyUrl')"
          :error="fieldError('privacyPolicyUrl')"
          :readonly="!access.canEdit.value"
        />
        <FormField
          id="settings-imprint"
          v-model="settings.imprintUrl"
          type="url"
          :label="t('projects.fields.imprintUrl')"
          :error="fieldError('imprintUrl')"
          :readonly="!access.canEdit.value"
        />
      </SettingsSection>

      <ProjectCopySettings
        v-if="access.isAgency.value && access.canEdit.value"
        :project="project"
      />

      <SettingsSection
        :title="t('projects.settings.sharing')"
        :description="t('projects.settings.sharingHint')"
      >
        <FormField
          id="settings-cookie-domain"
          v-model="settings.cookieDomain"
          :label="t('projects.fields.cookieDomain')"
          :description="t('projects.settings.cookieDomainHint')"
          :error="fieldError('cookieDomain')"
          :readonly="!access.canEdit.value"
        />
        <label class="flex items-start gap-2 text-sm">
          <Checkbox
            v-model="settings.linkHandoff"
            class="mt-0.5"
            :disabled="!access.canEdit.value"
          />
          <span class="grid gap-0.5">
            <span class="font-medium text-primary">{{ t('projects.fields.linkHandoff') }}</span>
            <span class="text-muted">{{ t('projects.settings.linkHandoffHint') }}</span>
          </span>
        </label>
      </SettingsSection>

      <SettingsSection
        v-if="access.isAgency.value && access.canEdit.value"
        :title="t('projects.settings.deleteTitle')"
        :description="t('projects.settings.deleteHint')"
        destructive
      >
        <Button
          type="button"
          variant="destructive"
          class="justify-self-start"
          :loading="remove.isPending.value"
          @click="destroy"
        >
          {{ t('projects.settings.delete') }}
        </Button>
      </SettingsSection>
    </div>

    <div
      v-if="access.canEdit.value"
      class="flex justify-end"
    >
      <Button
        variant="primary"
        type="submit"
        :loading="save.isPending.value"
        :disabled="!dirty"
      >
        {{ t('actions.save') }}
      </Button>
    </div>
  </form>
</template>
