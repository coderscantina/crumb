<script setup lang="ts">
import type { ConflictError } from '@kit/reactive-vue'
import { useMediaQuery } from '@vueuse/core'

import Icon from '~/components/Icon.vue'
import EditorBar from '~/components/projects/EditorBar.vue'
import PreviewPanel from '~/components/projects/PreviewPanel.vue'
import PreviewSheet from '~/components/projects/PreviewSheet.vue'
import SectionError from '~/components/projects/SectionError.vue'
import TextLinkChip from '~/components/projects/TextLinkChip.vue'
import TextWithLinks from '~/components/projects/TextWithLinks.vue'
import { Badge } from '~/components/ui/badge'
import { Button } from '~/components/ui/button'
import { SelectField } from '~/components/ui/form'
import { Input } from '~/components/ui/input'
import { Label } from '~/components/ui/label'
import { Skeleton } from '~/components/ui/skeleton'
import { Switch } from '~/components/ui/switch'
import { Tabs, TabsList, TabsTrigger } from '~/components/ui/tabs'
import { Textarea } from '~/components/ui/textarea'
import { useProjectAccess } from '~/composables/useProjectAccess'
import { useUnsavedChanges } from '~/composables/useUnsavedChanges'
import { splitLinks, type TextLink, withTexts } from '~/lib/banner-texts'
import { shippedDrafts } from '~/lib/locale-drafts'
import { useReactiveForm, useReactiveMutation, useReactiveQuery } from '~/lib/reactive'
import { sameJson } from '~/lib/same-json'
import { useI18n } from '~/plugins/i18n'

/**
 * The banner texts per language. A field left empty uses the shipped text,
 * shown in it; what is typed overrides it for this project, and the shipped
 * text stays visible under the field. A second language can sit beside the
 * one being edited, as visitors read it. Edits in several languages are
 * kept while switching and saved together. Text changes never ask visitors
 * again.
 *
 * The banner preview shows the language being edited with the unsaved
 * texts: beside the texts from 1280 px, behind a Preview button in the save
 * bar below. `{privacyPolicy}` and `{imprint}` read as chips that say where
 * the link goes.
 *
 * Each language says who stands behind its shipped texts: the DE and EN
 * source waits for a legal review, a translation may still be an AI draft
 * nobody checked. A tab with drafts carries a mark, and where only some
 * texts of a language are drafts, those fields say so.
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
  'placeholderAllow',
  'alwaysOn',
  'serviceCount',
  'privacyPolicy',
  'imprint',
] as const
const COOKIES = [
  'cookieName',
  'cookieType',
  'cookieRetention',
  'cookieSession',
  'cookiePersistent',
  'cookieProvider',
  'consentId',
  'consentDate',
  'consentNone',
  'consentAllowed',
  'consentChange',
  'cookieChoices',
  'cookieChoicesDescription',
] as const
const LONG = new Set(['description', 'placeholder', 'cookieChoicesDescription'])
const NONE = 'none'

const sources = useReactiveQuery('projects.textSources')
const services = useReactiveQuery('projects.services', () => ({ projectId: props.project.id }))

const form = useReactiveForm(() => props.project, { fields: ['texts'], equals: sameJson })

const locale = ref(props.project.defaultLocale)
const compare = ref(NONE)
const term = ref('')
const changedOnly = ref(false)

// A language removed in the project settings takes its tab along.
watch(
  () => props.project.locales,
  (locales) => {
    if (!locales.includes(locale.value)) locale.value = props.project.defaultLocale
    if (!locales.includes(compare.value)) compare.value = NONE
  }
)
watch(locale, (code) => {
  if (compare.value === code) compare.value = NONE
})

const sourceOf = (code: string) =>
  sources.data.value?.find((candidate) => candidate.locale === code)

const overrides = (code: string): Record<string, string> => form.fields.texts[code] ?? {}

const update = (path: string, value: string | number) => {
  const texts = { ...overrides(locale.value) }
  if (String(value) === '') delete texts[path]
  else texts[path] = String(value)

  const all = { ...form.fields.texts, [locale.value]: texts }
  // The server drops a language without overrides; hold the same shape.
  if (Object.keys(texts).length === 0) delete all[locale.value]
  form.fields.texts = all
}

/** Every text of the project: where it is stored and what each language ships for it. */
const groups = computed(() => {
  const data = services.data.value
  const shipped = (
    code: string,
    read: (source: App.Data.LocaleSourceData) => string | undefined
  ) => {
    const source = sourceOf(code)
    return (source && read(source)) ?? ''
  }

  const banner = (keys: readonly string[]) =>
    keys.map((key) => ({
      path: `banner.${key}`,
      label: t(`projects.texts.keys.${key}`),
      shipped: (code: string) => shipped(code, (source) => source.banner[key]),
      long: LONG.has(key),
    }))

  return [
    { id: 'banner', title: t('projects.texts.banner'), fields: banner(BANNER) },
    { id: 'cookies', title: t('projects.texts.cookies'), fields: banner(COOKIES) },
    {
      id: 'categories',
      title: t('projects.texts.categories'),
      fields: (data?.categories ?? []).flatMap((category) => {
        const name = category.name ?? t(`projects.categories.${category.key}`)
        return [
          {
            path: `categories.${category.key}.name`,
            label: t('projects.texts.name', { of: name }),
            shipped: (code: string) =>
              shipped(code, (source) => source.categories[category.key]?.name) ||
              (category.name ?? ''),
            long: false,
          },
          {
            path: `categories.${category.key}.description`,
            label: t('projects.texts.description', { of: name }),
            shipped: (code: string) =>
              shipped(code, (source) => source.categories[category.key]?.description) ||
              (category.description ?? ''),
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
        shipped: (code: string) =>
          (service.catalogKey
            ? shipped(code, (source) => source.services[service.catalogKey ?? '']?.description)
            : '') || service.description,
        long: true,
      })),
    },
  ]
})

const shown = computed(() => {
  const needle = term.value.trim().toLowerCase()
  const own = overrides(locale.value)

  return groups.value
    .map((group) => ({
      ...group,
      fields: group.fields
        .map((field) => ({
          ...field,
          value: own[field.path] ?? '',
          fallback: field.shipped(locale.value),
          other:
            compare.value === NONE
              ? null
              : overrides(compare.value)[field.path] || field.shipped(compare.value),
        }))
        .filter((field) => !changedOnly.value || field.value !== '')
        .filter(
          (field) =>
            needle === '' ||
            [field.label, field.value, field.fallback].some((text) =>
              text.toLowerCase().includes(needle)
            )
        ),
    }))
    .filter((group) => group.fields.length > 0)
})

const preview = useReactiveQuery('projects.preview', () => ({ projectId: props.project.id }))
const wide = useMediaQuery('(width >= 80rem)')

/** The edited language as visitors would read it once saved: the override, or the shipped text. */
const previewTexts = computed(() => {
  const file = preview.data.value?.locales[locale.value]
  if (!file) return null
  const own = overrides(locale.value)
  const texts: Record<string, string> = {}
  for (const field of groups.value.flatMap((group) => group.fields)) {
    const text = own[field.path] || field.shipped(locale.value)
    if (text !== '') texts[field.path] = text
  }
  return withTexts(file, texts)
})

const LINK_URLS = { privacyPolicy: 'privacyPolicyUrl', imprint: 'imprintUrl' } as const

/** What a link placeholder reads as in a language, and where it goes. */
const link = (code: string, name: TextLink) => ({
  label:
    overrides(code)[`banner.${name}`] ||
    sourceOf(code)?.banner[name] ||
    t(`projects.texts.keys.${name}`),
  url: props.project[LINK_URLS[name]],
})
const linksFor = (code: string) => ({
  privacyPolicy: link(code, 'privacyPolicy'),
  imprint: link(code, 'imprint'),
})
const links = computed(() => linksFor(locale.value))

const linksIn = (text: string): TextLink[] => [
  ...new Set(splitLinks(text).flatMap((part) => ('link' in part ? [part.link] : []))),
]

const total = computed(() => groups.value.reduce((sum, group) => sum + group.fields.length, 0))

/** The paths each language would ship as an unchecked AI draft, with the unsaved overrides. */
const drafts = computed(
  () =>
    new Map(
      props.project.locales.map((code) => [
        code,
        new Set(
          shippedDrafts(sourceOf(code), overrides(code), services.data.value?.services ?? [])
        ),
      ])
    )
)
const draftsIn = (code: string) => drafts.value.get(code) ?? new Set<string>()

/** Who stands behind the shipped texts of the language being edited. */
const review = computed(() => {
  const source = sourceOf(locale.value)
  if (!source) return null
  const count = draftsIn(locale.value).size
  if (source.locale === 'de' || source.locale === 'en')
    return source.reviewed
      ? null
      : ({ tone: 'warning', text: t('projects.texts.review.source') } as const)
  if (count === 0) return { tone: 'muted', text: t('projects.texts.review.checked') } as const
  return {
    tone: 'warning',
    text:
      count >= total.value
        ? t('projects.texts.review.allDrafts')
        : t('projects.texts.review.someDrafts', { count }),
  } as const
})

/** Marks single fields only when a language mixes drafts and checked texts. */
const marksFields = computed(() => {
  const count = draftsIn(locale.value).size
  return count > 0 && count < total.value
})
const changed = (code: string) => Object.keys(overrides(code)).length

/** The languages whose overrides differ from what is stored. */
const dirtyLocales = computed(() => {
  const stored = form.base.value?.texts ?? {}
  return props.project.locales.filter((code) => !sameJson(overrides(code), stored[code] ?? {}))
})

const save = useReactiveMutation('projects.updateTexts', {
  onConflict: (error: ConflictError<App.Data.ProjectData>) => form.apply(error.current),
})
const saving = ref(false)

useUnsavedChanges(() => form.isDirty.value)

/** One mutation per language, each on the version the one before returned. */
const submit = async () => {
  if (!form.base.value || saving.value) return
  saving.value = true
  let saved: App.Data.ProjectData | null = null

  try {
    for (const code of dirtyLocales.value) {
      const { result } = await save.mutateAsync({
        id: props.project.id,
        version: (saved ?? form.base.value).version,
        locale: code,
        texts: overrides(code),
      })
      saved = result
    }
  } catch {
    // A conflict went to the form through onConflict; anything else was shown as a toast.
  } finally {
    // Whatever was saved is the new base, under the edits that are still open.
    if (saved) {
      const mine = form.fields.texts
      form.reset()
      form.apply(saved)
      form.fields.texts = mine
    }
    saving.value = false
  }
}

const localeOptions = computed(() => [
  { value: NONE, label: t('projects.texts.noCompare') },
  ...props.project.locales
    .filter((code) => code !== locale.value)
    .map((code) => ({ value: code, label: t(`projects.locales.${code}`) })),
])
</script>

<template>
  <form
    class="grid grid-cols-1 gap-3 xl:grid-cols-[minmax(0,1fr)_minmax(0,28rem)] xl:items-start"
    @submit.prevent="submit"
  >
    <div class="grid min-w-0 grid-cols-1 content-start gap-3">
      <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
        <Tabs
          v-model="locale"
          class="max-w-full min-w-0"
        >
          <TabsList :aria-label="t('projects.texts.language')">
            <TabsTrigger
              v-for="code in project.locales"
              :key="code"
              :value="code"
            >
              {{ t(`projects.locales.${code}`) }}
              <span
                v-if="changed(code) > 0"
                class="text-xs text-muted tabular-nums"
                :title="t('projects.texts.changedCount', { count: changed(code) })"
                >{{ changed(code) }}</span
              >
              <Icon
                v-if="draftsIn(code).size > 0"
                name="lucide:sparkles"
                class="size-3.5 text-warning"
                role="img"
                :aria-label="t('projects.texts.review.tab')"
                :title="t('projects.texts.review.tab')"
                data-locale-drafts
              />
            </TabsTrigger>
          </TabsList>
        </Tabs>
      </div>

      <p
        v-if="review"
        class="flex items-start gap-2 text-sm text-pretty"
        :class="review.tone === 'warning' ? 'text-primary' : 'text-muted'"
        data-locale-review
      >
        <Icon
          :name="review.tone === 'warning' ? 'lucide:sparkles' : 'lucide:check'"
          class="mt-0.5 shrink-0"
          :class="review.tone === 'warning' ? 'text-warning' : ''"
          aria-hidden="true"
        />
        {{ review.text }}
      </p>

      <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
        <div
          class="flex h-9 min-w-48 flex-1 items-center gap-2 rounded-control bg-input px-3 focus-within:shadow-[inset_0_0_0_1px_var(--color-ring)] sm:max-w-80"
        >
          <Icon
            name="lucide:search"
            class="shrink-0 text-muted"
            aria-hidden="true"
          />
          <input
            v-model="term"
            type="search"
            data-shortcut-search
            class="h-full min-w-0 flex-1 bg-transparent text-primary outline-none placeholder:text-muted [&::-webkit-search-cancel-button]:hidden"
            :aria-label="t('projects.texts.search')"
            :placeholder="t('projects.texts.search')"
          />
        </div>
        <label class="flex items-center gap-2 text-sm text-primary select-none">
          <Switch v-model="changedOnly" />
          {{ t('projects.texts.changedOnly') }}
        </label>
        <div
          v-if="project.locales.length > 1"
          class="w-48 sm:ml-auto"
        >
          <label
            for="texts-compare"
            class="sr-only"
            >{{ t('projects.texts.compare') }}</label
          >
          <SelectField
            id="texts-compare"
            v-model="compare"
            name="compare"
            :options="localeOptions"
          />
        </div>
      </div>

      <div
        v-if="sources.isPending.value || services.isPending.value"
        class="grid gap-3"
        aria-busy="true"
      >
        <Skeleton class="h-96 rounded-panel" />
        <Skeleton class="h-64 rounded-panel" />
      </div>

      <SectionError
        v-else-if="sources.isError.value && !sources.data.value"
        :title="t('projects.texts.loadError')"
        @retry="sources.refetch()"
      />

      <template v-else>
        <p
          v-if="shown.length === 0"
          class="rounded-panel border border-dashed border-border px-6 py-12 text-center text-muted"
        >
          {{
            term.trim() !== ''
              ? t('projects.texts.noMatches', { term })
              : t('projects.texts.noneChanged', { total })
          }}
        </p>

        <section
          v-for="group in shown"
          :key="group.id"
          class="rounded-panel border border-panel-border bg-panel"
          :data-texts="group.id"
        >
          <header
            class="flex min-h-13 flex-wrap items-center gap-x-2.5 py-2 pr-3 pl-4.5 select-none"
          >
            <h2 class="text-base font-semibold text-primary">{{ group.title }}</h2>
            <span
              v-if="group.id === 'banner'"
              class="text-sm text-muted"
              >{{ t('projects.texts.bannerHint') }}</span
            >
          </header>
          <div class="grid gap-5 px-4.5 pb-4.5">
            <div
              v-for="field in group.fields"
              :key="`${locale}:${field.path}`"
              class="grid grid-cols-1 gap-x-5 gap-y-1.5"
              :class="field.other !== null ? 'lg:grid-cols-2' : ''"
              :data-text="field.path"
            >
              <div class="grid min-w-0 grid-cols-1 content-start gap-1.5">
                <div class="flex min-h-6 items-center gap-2">
                  <Label :for="`text-${field.path}`">{{ field.label }}</Label>
                  <Badge
                    v-if="marksFields && field.value === '' && draftsIn(locale).has(field.path)"
                    variant="warning"
                    size="sm"
                    data-text-draft
                  >
                    {{ t('projects.texts.review.field') }}
                  </Badge>
                  <template v-if="field.value !== ''">
                    <Badge
                      variant="surface"
                      size="sm"
                    >
                      {{ t('projects.texts.changed') }}
                    </Badge>
                    <Button
                      v-if="access.canEdit.value"
                      type="button"
                      variant="ghost"
                      size="xs"
                      class="ml-auto"
                      @click="update(field.path, '')"
                    >
                      <Icon name="lucide:undo-2" />
                      {{ t('projects.texts.useShipped') }}
                    </Button>
                  </template>
                </div>
                <Textarea
                  v-if="field.long"
                  :id="`text-${field.path}`"
                  :model-value="field.value"
                  :placeholder="field.fallback"
                  :rows="field.path === 'banner.description' ? 5 : 3"
                  class="field-sizing-content"
                  :lang="locale"
                  :readonly="!access.canEdit.value"
                  @update:model-value="(value) => update(field.path, value)"
                />
                <Input
                  v-else
                  :id="`text-${field.path}`"
                  :model-value="field.value"
                  :placeholder="field.fallback"
                  :lang="locale"
                  :readonly="!access.canEdit.value"
                  @update:model-value="(value) => update(field.path, value)"
                />
                <p
                  v-if="linksIn(field.value || field.fallback).length > 0"
                  class="flex flex-wrap items-center gap-1.5 text-sm text-muted"
                  data-text-links
                >
                  <span class="select-none">{{ t('projects.texts.links') }}</span>
                  <TextLinkChip
                    v-for="name in linksIn(field.value || field.fallback)"
                    :key="name"
                    :label="links[name].label"
                    :url="links[name].url"
                  />
                </p>
                <p
                  v-if="field.value !== '' && field.fallback !== ''"
                  class="text-sm text-pretty text-muted"
                  :lang="locale"
                >
                  <span class="select-none">{{ t('projects.texts.shipped') }}</span>
                  <TextWithLinks
                    :text="field.fallback"
                    :links="links"
                  />
                </p>
              </div>
              <div
                v-if="field.other !== null"
                class="grid content-start gap-1.5"
              >
                <p class="flex min-h-6 items-center text-sm text-muted select-none max-lg:hidden">
                  {{ t(`projects.locales.${compare}`) }}
                </p>
                <p
                  class="min-h-9 rounded-control bg-fill/60 px-3 py-1.5 text-pretty whitespace-pre-line text-muted select-text"
                  :lang="compare"
                >
                  <span class="mr-1 font-medium text-muted uppercase select-none lg:hidden">{{
                    compare
                  }}</span
                  ><TextWithLinks
                    :text="field.other"
                    :links="linksFor(compare)"
                  />
                </p>
              </div>
            </div>
          </div>
        </section>
      </template>

      <EditorBar
        v-if="access.canEdit.value"
        :dirty="form.isDirty.value"
        :saving="saving"
        :conflicts="form.conflicts.value.length"
        :label="t('projects.texts.save')"
        @save="submit"
        @reset="form.reset()"
      >
        <PreviewSheet
          v-if="!wide"
          :config="preview.data.value?.config ?? null"
          :texts="previewTexts"
          :error="preview.isError.value"
          @retry="preview.refetch()"
        />
      </EditorBar>
    </div>

    <PreviewPanel
      v-if="wide"
      class="sticky top-shell-gutter"
      :config="preview.data.value?.config ?? null"
      :texts="previewTexts"
      :error="preview.isError.value"
      @retry="preview.refetch()"
    />
  </form>
</template>
