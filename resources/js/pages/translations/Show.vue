<script setup lang="ts">
import { useQuery, useQueryClient } from '@tanstack/vue-query'
import { toast } from 'vue-sonner'

import { api } from '~/api'
import PageActions from '~/components/app/PageActions.vue'
import Icon from '~/components/Icon.vue'
import { Alert, AlertDescription } from '~/components/ui/alert'
import { Badge } from '~/components/ui/badge'
import { Button } from '~/components/ui/button'
import { Checkbox } from '~/components/ui/checkbox'
import { Input } from '~/components/ui/input'
import { Label } from '~/components/ui/label'
import { Skeleton } from '~/components/ui/skeleton'
import { Tabs, TabsList, TabsTrigger } from '~/components/ui/tabs'
import { Textarea } from '~/components/ui/textarea'
import { usePageMeta } from '~/composables/usePageMeta'
import { useUnsavedChanges } from '~/composables/useUnsavedChanges'
import { queryKeys } from '~/lib/query-keys'
import { runtimeConfig } from '~/lib/runtime-config'
import { toastError } from '~/lib/toast-error'
import { useI18n } from '~/plugins/i18n'

/**
 * Checks one translation against its DE and EN source, text by text. A
 * person fixes a text or confirms it as it is, ticks it, and saves the
 * ticked ones as checked. Stale texts can be drafted again by the AI action
 * first; a draft is never checked until a person ticks it.
 */
const { t } = useI18n()
const route = useRoute()
const queryClient = useQueryClient()

const locale = computed(() => String(route.params.locale))
const translation = useQuery({
  queryKey: computed(() => queryKeys.translation(locale.value)),
  queryFn: () => api.translations.show(locale.value),
})

const values = ref<Record<string, string>>({})
const marked = ref(new Set<string>())
const filter = ref<'open' | 'all'>('open')
const drafting = ref(false)
const saving = ref(false)

/** Takes the server's texts, keeping what the person already ticked. */
const load = (data: App.Data.TranslationData) => {
  values.value = Object.fromEntries(
    data.entries.map((entry) => [
      entry.path,
      marked.value.has(entry.path) ? (values.value[entry.path] ?? '') : (entry.text ?? ''),
    ])
  )
}
watch(
  () => translation.data.value,
  (data) => data && load(data),
  { immediate: true }
)

const language = computed(() => t(`projects.locales.${locale.value}`))
usePageMeta(() => ({
  title: language.value,
  breadcrumbs: [
    { label: t('translations.title'), to: { name: 'translations' } },
    { label: language.value },
  ],
}))
useUnsavedChanges(() => marked.value.size > 0)

const editable = computed(() => translation.data.value?.editable === true)
const stale = computed(
  () => (translation.data.value?.entries ?? []).filter((entry) => entry.stale).length
)

const label = (path: string): string => {
  const [group = '', key = '', field = ''] = path.split('.')
  if (group === 'banner') return t(`projects.texts.keys.${key}`)
  const of = group === 'categories' ? t(`projects.categories.${key}`) : key
  return field === 'name' ? t('translations.name', { of }) : t('translations.about', { of })
}

const groups = computed(() => {
  const entries = (translation.data.value?.entries ?? []).filter(
    (entry) => filter.value === 'all' || entry.stale || entry.state !== 'checked'
  )
  return (['banner', 'categories', 'services'] as const)
    .map((id) => ({
      id,
      entries: entries.filter((entry) => entry.path.startsWith(`${id}.`)),
    }))
    .filter((group) => group.entries.length > 0)
})

const long = (entry: App.Data.TranslationEntryData) => entry.en.length > 60

const mark = (path: string, on: boolean) => {
  const next = new Set(marked.value)
  if (on) next.add(path)
  else next.delete(path)
  marked.value = next
}

const update = (path: string, value: string | number) => {
  values.value = { ...values.value, [path]: String(value) }
  mark(path, true)
}

const stored = (data: App.Data.TranslationData) => {
  queryClient.setQueryData(queryKeys.translation(locale.value), data)
  void queryClient.invalidateQueries({ queryKey: queryKeys.translations(), exact: true })
}

const save = async () => {
  saving.value = true
  try {
    const texts = Object.fromEntries(
      [...marked.value].map((path) => [path, values.value[path] ?? ''])
    )
    const data = await api.translations.check(locale.value, texts)
    marked.value = new Set()
    stored(data)
    toast.success(t('translations.saved'))
  } catch (error) {
    toastError(t, 'translations.saveError', error)
  } finally {
    saving.value = false
  }
}

const draft = async () => {
  drafting.value = true
  try {
    const result = await api.translations.draft(locale.value)
    stored(result.translation)
    toast.success(t('translations.drafted', { count: result.drafted }))
  } catch (error) {
    toastError(t, 'translations.draftError', error)
  } finally {
    drafting.value = false
  }
}

const badge = (entry: App.Data.TranslationEntryData) =>
  entry.stale
    ? { variant: 'warning' as const, text: t('translations.states.stale') }
    : entry.state === 'checked'
      ? { variant: 'success' as const, text: t('translations.states.checked') }
      : { variant: 'ai' as const, text: t('translations.states.ai-draft') }
</script>

<template>
  <form
    class="grid gap-6"
    @submit.prevent="save"
  >
    <PageActions v-if="editable && runtimeConfig.features.ai && stale > 0">
      <Button
        type="button"
        :loading="drafting"
        @click="draft"
      >
        <Icon name="lucide:sparkles" />
        {{ t('translations.draft') }}
      </Button>
    </PageActions>

    <div class="flex flex-wrap items-center justify-between gap-3">
      <Tabs v-model="filter">
        <TabsList>
          <TabsTrigger value="open">{{ t('translations.filters.open') }}</TabsTrigger>
          <TabsTrigger value="all">{{ t('translations.filters.all') }}</TabsTrigger>
        </TabsList>
      </Tabs>
      <Badge
        v-if="translation.data.value && !translation.data.value.reviewed"
        variant="warning"
        size="sm"
      >
        {{ t('translations.notReviewed') }}
      </Badge>
    </div>

    <Alert
      v-if="translation.data.value && !editable"
      color="info"
    >
      <AlertDescription>{{ t('translations.readOnly') }}</AlertDescription>
    </Alert>

    <div
      v-if="translation.isPending.value"
      class="grid gap-3"
    >
      <Skeleton class="h-32 rounded-panel" />
      <Skeleton class="h-32 rounded-panel" />
    </div>

    <p
      v-else-if="groups.length === 0"
      class="rounded-panel border border-dashed border-border py-8 text-center text-sm text-muted"
    >
      {{ t('translations.openEmpty') }}
    </p>

    <section
      v-for="group in groups"
      :key="group.id"
      class="grid gap-3"
      :aria-labelledby="`group-${group.id}`"
    >
      <h2
        :id="`group-${group.id}`"
        class="text-base font-semibold text-primary"
      >
        {{ t(`translations.groups.${group.id}`) }}
      </h2>

      <article
        v-for="entry in group.entries"
        :key="entry.path"
        class="grid gap-3 rounded-panel border border-border bg-card p-4"
      >
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div class="flex items-center gap-2">
            <Label
              :for="`text-${entry.path}`"
              class="font-semibold"
            >
              {{ label(entry.path) }}
            </Label>
            <Badge
              :variant="badge(entry).variant"
              size="sm"
            >
              {{ badge(entry).text }}
            </Badge>
          </div>
          <label
            v-if="editable"
            class="flex cursor-pointer items-center gap-2 text-sm"
          >
            <Checkbox
              :model-value="marked.has(entry.path)"
              @update:model-value="(value) => mark(entry.path, value === true)"
            />
            {{ t('translations.markChecked') }}
          </label>
        </div>

        <p
          v-if="entry.stale"
          class="text-sm text-warning"
        >
          {{ t('translations.staleHint') }}
        </p>

        <div class="grid gap-3 lg:grid-cols-3">
          <div class="grid content-start gap-1">
            <span class="text-xs text-muted">{{ t('translations.sourceDe') }}</span>
            <p
              lang="de"
              class="text-sm"
            >
              {{ entry.de }}
            </p>
          </div>
          <div class="grid content-start gap-1">
            <span class="text-xs text-muted">{{ t('translations.sourceEn') }}</span>
            <p
              lang="en"
              class="text-sm"
            >
              {{ entry.en }}
            </p>
          </div>
          <Textarea
            v-if="long(entry)"
            :id="`text-${entry.path}`"
            :lang="locale"
            :model-value="values[entry.path] ?? ''"
            :rows="entry.path === 'banner.description' ? 7 : 3"
            :readonly="!editable"
            @update:model-value="(value) => update(entry.path, value)"
          />
          <Input
            v-else
            :id="`text-${entry.path}`"
            :lang="locale"
            :model-value="values[entry.path] ?? ''"
            :readonly="!editable"
            @update:model-value="(value) => update(entry.path, value)"
          />
        </div>
      </article>
    </section>

    <div
      v-if="editable"
      class="sticky bottom-4 flex justify-end"
    >
      <Button
        variant="primary"
        type="submit"
        :loading="saving"
        :disabled="marked.size === 0"
      >
        {{ t('translations.save') }}
        <Badge
          v-if="marked.size > 0"
          size="sm"
        >
          {{ marked.size }}
        </Badge>
      </Button>
    </div>
  </form>
</template>
