<script setup lang="ts">
import { type ConflictError, ValidationError } from '@kit/reactive-vue'

import SettingsSection from '~/components/account/SettingsSection.vue'
import FormField from '~/components/FormField.vue'
import EditorBar from '~/components/projects/EditorBar.vue'
import ProjectCopySettings from '~/components/projects/ProjectCopySettings.vue'
import { Badge } from '~/components/ui/badge'
import { Button } from '~/components/ui/button'
import { Checkbox } from '~/components/ui/checkbox'
import { SelectField } from '~/components/ui/form'
import { Label } from '~/components/ui/label'
import { Textarea } from '~/components/ui/textarea'
import { useConfirm } from '~/composables/useConfirm'
import { useProjectAccess } from '~/composables/useProjectAccess'
import { useUnsavedChanges } from '~/composables/useUnsavedChanges'
import { lines } from '~/lib/lines'
import { useReactiveForm, useReactiveMutation, useReactiveQuery } from '~/lib/reactive'
import { sameJson } from '~/lib/same-json'
import { useI18n } from '~/plugins/i18n'

/**
 * Name, domains, shared consent, languages and the links every banner
 * carries, then the team template and copying another project's settings. With consent shared across subdomains a TCF banner also links
 * the page about the group of sites (0023), so that field shows there.
 */
const props = defineProps<{ project: App.Data.ProjectData }>()

const { t } = useI18n()
const router = useRouter()
const { confirm } = useConfirm()
const access = useProjectAccess(() => props.project)
const sources = useReactiveQuery('projects.textSources')
const tcf = useReactiveQuery('tcfSettings.show', () => ({ projectId: props.project.id }))
const usesTcf = computed(() => tcf.data.value?.enabled === true && tcf.data.value.cmpId !== null)

const form = useReactiveForm(() => props.project, {
  fields: [
    'name',
    'domains',
    'cookieDomain',
    'defaultLocale',
    'locales',
    'privacyPolicyUrl',
    'imprintUrl',
    'groupUrl',
  ],
  equals: sameJson,
})
const settings = form.fields

// The domains are typed one per line; the form holds them as the list the server stores.
const domainText = ref(settings.domains.join('\n'))
watch(
  () => settings.domains,
  (domains) => {
    if (!sameJson(lines(domainText.value), domains)) domainText.value = domains.join('\n')
  }
)
watch(domainText, (text) => {
  if (!sameJson(lines(text), settings.domains)) settings.domains = lines(text)
})

const save = useReactiveMutation('projects.update', {
  onSuccess: (project) => form.apply(project),
  onConflict: (error: ConflictError<App.Data.ProjectData>) => form.apply(error.current),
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

useUnsavedChanges(() => form.isDirty.value)

/** Offered languages in the order the banner ships them, whatever order they were ticked in. */
const offered = computed(() => (sources.data.value ?? []).map((source) => source.locale))
const setLocales = (locales: string[]) => {
  settings.locales = offered.value.filter((code) => locales.includes(code))
  if (!settings.locales.includes(settings.defaultLocale))
    settings.defaultLocale = settings.locales[0] ?? settings.defaultLocale
}
const toggleLocale = (locale: string, on: boolean | 'indeterminate') =>
  setLocales(
    on === true ? [...settings.locales, locale] : settings.locales.filter((code) => code !== locale)
  )
const all = computed(
  () => offered.value.length > 0 && settings.locales.length === offered.value.length
)

const submit = () => {
  if (!form.base.value) return
  save.mutate({
    id: props.project.id,
    version: form.base.value.version,
    name: settings.name,
    domains: settings.domains,
    defaultLocale: settings.defaultLocale,
    locales: settings.locales,
    privacyPolicyUrl: settings.privacyPolicyUrl || null,
    imprintUrl: settings.imprintUrl || null,
    cookieDomain: settings.cookieDomain?.trim().toLowerCase() || null,
    groupUrl: settings.groupUrl || null,
  })
}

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
      <SettingsSection
        :title="t('projects.settings.site')"
        :description="t('projects.settings.siteHint')"
      >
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
            v-model="domainText"
            :rows="3"
            class="font-mono text-sm"
            placeholder="www.example.com"
            spellcheck="false"
            :readonly="!access.canEdit.value"
            :aria-invalid="fieldError('domains') ? true : undefined"
          />
          <p
            v-if="fieldError('domains')"
            class="text-sm text-destructive"
          >
            {{ fieldError('domains') }}
          </p>
        </div>
        <FormField
          v-if="!project.parentId"
          id="settings-cookie-domain"
          :model-value="settings.cookieDomain ?? ''"
          :label="t('projects.fields.cookieDomain')"
          :description="t('projects.settings.cookieDomainHint')"
          :error="fieldError('cookieDomain')"
          :readonly="!access.canEdit.value"
          @update:model-value="(domain) => (settings.cookieDomain = domain)"
        />
        <FormField
          v-if="!project.parentId && settings.cookieDomain?.trim()"
          id="settings-group-url"
          :model-value="settings.groupUrl ?? ''"
          type="url"
          :label="t('projects.fields.groupUrl')"
          :description="
            t(usesTcf ? 'projects.settings.groupUrlTcf' : 'projects.settings.groupUrlHint', {
              domain: settings.cookieDomain.trim(),
            })
          "
          :error="fieldError('groupUrl')"
          :readonly="!access.canEdit.value"
          :required="usesTcf"
          data-settings-group
          @update:model-value="(url) => (settings.groupUrl = url)"
        />
      </SettingsSection>

      <SettingsSection
        :title="t('projects.settings.languages')"
        :description="t('projects.settings.languagesHint')"
      >
        <div class="flex flex-wrap items-center justify-between gap-2">
          <p class="text-sm text-muted tabular-nums">
            {{
              t('projects.settings.languageCount', {
                count: settings.locales.length,
                total: offered.length,
              })
            }}
          </p>
          <Button
            v-if="access.canEdit.value && offered.length > 0"
            type="button"
            variant="default"
            size="sm"
            @click="setLocales(all ? [settings.defaultLocale] : offered)"
          >
            {{ all ? t('projects.settings.onlyDefault') : t('projects.settings.selectAll') }}
          </Button>
        </div>
        <div class="grid grid-cols-[repeat(auto-fill,minmax(11rem,1fr))] gap-x-4 gap-y-0.5">
          <label
            v-for="source in sources.data.value ?? []"
            :key="source.locale"
            class="-mx-2 flex min-h-8 cursor-pointer items-center gap-2.5 rounded-control px-2 hover:bg-fill has-focus-visible:bg-fill"
          >
            <Checkbox
              :model-value="settings.locales.includes(source.locale)"
              :disabled="!access.canEdit.value || source.locale === settings.defaultLocale"
              @update:model-value="(on) => toggleLocale(source.locale, on)"
            />
            <span class="min-w-0 flex-1 truncate text-primary">{{
              t(`projects.locales.${source.locale}`)
            }}</span>
            <Badge
              v-if="source.locale === settings.defaultLocale"
              variant="surface"
              size="sm"
            >
              {{ t('projects.settings.default') }}
            </Badge>
          </label>
        </div>
        <div class="max-w-64">
          <SelectField
            id="settings-default-locale"
            v-model="settings.defaultLocale"
            name="defaultLocale"
            :label="t('projects.fields.defaultLocale')"
            :error="fieldError('defaultLocale') ?? fieldError('locales')"
            :disabled="!access.canEdit.value"
            :options="
              settings.locales.map((code) => ({
                value: code,
                label: t(`projects.locales.${code}`),
              }))
            "
          />
        </div>
      </SettingsSection>

      <SettingsSection
        :title="t('projects.settings.links')"
        :description="t('projects.settings.linksHint')"
      >
        <FormField
          id="settings-privacy"
          :model-value="settings.privacyPolicyUrl ?? ''"
          type="url"
          :label="t('projects.fields.privacyPolicyUrl')"
          :error="fieldError('privacyPolicyUrl')"
          :readonly="!access.canEdit.value"
          @update:model-value="(url) => (settings.privacyPolicyUrl = url)"
        />
        <FormField
          id="settings-imprint"
          :model-value="settings.imprintUrl ?? ''"
          type="url"
          :label="t('projects.fields.imprintUrl')"
          :error="fieldError('imprintUrl')"
          :readonly="!access.canEdit.value"
          @update:model-value="(url) => (settings.imprintUrl = url)"
        />
      </SettingsSection>

      <ProjectCopySettings
        v-if="access.isAgency.value && access.canEdit.value"
        :project="project"
      />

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

    <EditorBar
      v-if="access.canEdit.value"
      :dirty="form.isDirty.value"
      :saving="save.isPending.value"
      :conflicts="form.conflicts.value.length"
      @save="submit"
      @reset="form.reset()"
    />
  </form>
</template>
