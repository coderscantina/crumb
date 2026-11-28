<script setup lang="ts">
import type { ConflictError } from '@kit/reactive-vue'

import SettingsSection from '~/components/account/SettingsSection.vue'
import { Badge } from '~/components/ui/badge'
import { Button } from '~/components/ui/button'
import { Input } from '~/components/ui/input'
import { Label } from '~/components/ui/label'
import { Tabs, TabsList, TabsTrigger } from '~/components/ui/tabs'
import { Textarea } from '~/components/ui/textarea'
import { useProjectAccess } from '~/composables/useProjectAccess'
import { useUnsavedChanges } from '~/composables/useUnsavedChanges'
import { useReactiveMutation, useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * The banner texts per locale. Every field shows the shipped text it falls
 * back to; what is typed overrides it for this project. Text changes never
 * ask visitors again.
 */
const props = defineProps<{ project: App.Data.ProjectData }>()

const { t } = useI18n()
const access = useProjectAccess(() => props.project)

const BANNER = [
  'title',
  'description',
  'acceptAll',
  'rejectAll',
  'settings',
  'save',
  'close',
  'placeholder',
  'placeholderLoad',
  'privacyPolicy',
  'imprint',
  'cookieName',
  'cookieType',
  'cookieRetention',
  'cookieSession',
  'cookiePersistent',
  'cookieProvider',
  'consentId',
  'consentDate',
  'consentNone',
] as const
const LONG = new Set(['description', 'placeholder'])

const sources = useReactiveQuery('projects.textSources')
const services = useReactiveQuery('projects.services', () => ({ projectId: props.project.id }))

const locale = ref(props.project.defaultLocale)
const values = ref<Record<string, string>>({})
const dirty = ref(false)

const source = computed(() =>
  sources.data.value?.find((candidate) => candidate.locale === locale.value)
)

const load = (texts: Record<string, Record<string, string>>) => {
  values.value = { ...texts[locale.value] }
  dirty.value = false
}

watch(locale, () => load(props.project.texts))
watch(
  () => props.project.texts,
  (texts) => {
    if (!dirty.value) load(texts)
  },
  { immediate: true, deep: true }
)

const update = (path: string, value: string | number) => {
  values.value = { ...values.value, [path]: String(value) }
  dirty.value = true
}

const groups = computed(() => {
  const shipped = source.value
  const data = services.data.value
  return [
    {
      id: 'banner',
      title: t('projects.texts.banner'),
      fields: BANNER.map((key) => ({
        path: `banner.${key}`,
        label: t(`projects.texts.keys.${key}`),
        fallback: shipped?.banner[key] ?? '',
        long: LONG.has(key),
      })),
    },
    {
      id: 'categories',
      title: t('projects.texts.categories'),
      fields: (data?.categories ?? []).flatMap((category) => {
        const own = shipped?.categories[category.key]
        const name = category.name ?? t(`projects.categories.${category.key}`)
        return [
          {
            path: `categories.${category.key}.name`,
            label: t('projects.texts.name', { of: name }),
            fallback: own?.name ?? category.name ?? '',
            long: false,
          },
          {
            path: `categories.${category.key}.description`,
            label: t('projects.texts.description', { of: name }),
            fallback: own?.description ?? category.description ?? '',
            long: true,
          },
        ]
      }),
    },
    {
      id: 'services',
      title: t('projects.texts.services'),
      fields: (data?.services ?? []).map((service) => ({
        path: `services.${service.key}.description`,
        label: service.name,
        fallback:
          (service.catalogKey ? shipped?.services[service.catalogKey]?.description : undefined) ??
          service.description,
        long: true,
      })),
    },
  ]
})

const save = useReactiveMutation('projects.updateTexts', {
  onSuccess: () => {
    dirty.value = false
  },
  onConflict: (error: ConflictError<App.Data.ProjectData>) => {
    if (!dirty.value) load(error.current.texts)
  },
})

useUnsavedChanges(() => dirty.value)

const submit = () =>
  save.mutate({
    id: props.project.id,
    version: props.project.version,
    locale: locale.value,
    texts: values.value,
  })
</script>

<template>
  <form
    class="grid grid-cols-1 gap-6"
    @submit.prevent="submit"
  >
    <div class="flex flex-wrap items-center justify-between gap-3">
      <Tabs
        v-model="locale"
        class="max-w-full min-w-0"
      >
        <TabsList>
          <TabsTrigger
            v-for="code in project.locales"
            :key="code"
            :value="code"
          >
            {{ t(`projects.locales.${code}`) }}
          </TabsTrigger>
        </TabsList>
      </Tabs>
      <Badge
        v-if="source && !source.reviewed"
        variant="warning"
        size="sm"
      >
        {{ t('projects.texts.unreviewed') }}
      </Badge>
    </div>

    <div class="divide-y divide-border">
      <SettingsSection
        v-for="group in groups"
        :key="group.id"
        :title="group.title"
        :description="group.id === 'banner' ? t('projects.texts.bannerHint') : undefined"
      >
        <p
          v-if="group.fields.length === 0"
          class="text-sm text-muted"
        >
          {{ t('projects.services.none') }}
        </p>
        <div
          v-for="field in group.fields"
          :key="field.path"
          class="grid gap-1.5"
        >
          <Label :for="`text-${field.path}`">{{ field.label }}</Label>
          <Textarea
            v-if="field.long"
            :id="`text-${field.path}`"
            :model-value="values[field.path] ?? ''"
            :placeholder="field.fallback"
            :rows="field.path === 'banner.description' ? 5 : 3"
            :readonly="!access.canEdit.value"
            @update:model-value="(value) => update(field.path, value)"
          />
          <Input
            v-else
            :id="`text-${field.path}`"
            :model-value="values[field.path] ?? ''"
            :placeholder="field.fallback"
            :readonly="!access.canEdit.value"
            @update:model-value="(value) => update(field.path, value)"
          />
        </div>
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
        {{ t('projects.texts.save') }}
      </Button>
    </div>
  </form>
</template>
