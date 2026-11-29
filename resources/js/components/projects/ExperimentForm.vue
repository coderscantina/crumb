<script setup lang="ts">
import { ValidationError } from '@kit/reactive-vue'

import BannerPreview from '~/components/projects/BannerPreview.vue'
import { Button } from '~/components/ui/button'
import { SelectField } from '~/components/ui/form'
import { Input } from '~/components/ui/input'
import { Label } from '~/components/ui/label'
import { Tabs, TabsList, TabsTrigger } from '~/components/ui/tabs'
import { Textarea } from '~/components/ui/textarea'
import { useUnsavedChanges } from '~/composables/useUnsavedChanges'
import { useReactiveMutation, useReactiveQuery } from '~/lib/reactive'
import { sameJson } from '~/lib/same-json'
import { useI18n } from '~/plugins/i18n'

/**
 * Variant b of a banner experiment, with the real banner beside it. A new
 * draft starts from the main banner's look. The server enforces the same
 * guardrails as for the main theme; the preview checks that Reject all and
 * Accept all stay equal, and with custom CSS saving waits until they do.
 */
const props = defineProps<{
  project: App.Data.ProjectData
  experiment: App.Data.ExperimentData | null
}>()

const emit = defineEmits<{ saved: [] }>()

const { t } = useI18n()

const POSITIONS: Record<string, string[]> = {
  bar: ['bottom', 'top'],
  box: ['bottom-right', 'bottom-left', 'top-right', 'top-left', 'center'],
  modal: ['center'],
  inline: ['center'],
}
const COLORS = ['background', 'text', 'primary', 'secondary', 'border'] as const
const OTHER = ['font', 'radius', 'spacing', 'shadow'] as const
const TEXTS = ['title', 'description', 'acceptAll', 'rejectAll', 'settings'] as const

type Tokens = App.Data.ThemeTokensData
type Draft = {
  split: number
  layout: string
  position: string
  tokens: Tokens
  texts: Record<string, Record<string, string>>
}

const initial = (): Draft =>
  props.experiment
    ? {
        split: props.experiment.split,
        layout: props.experiment.layout,
        position: props.experiment.position,
        tokens: { ...props.experiment.tokens },
        texts: Object.fromEntries(
          Object.entries(props.experiment.texts).map(([code, texts]) => [code, { ...texts }])
        ),
      }
    : {
        split: 50,
        layout: props.project.layout,
        position: props.project.position,
        tokens: { ...props.project.tokens },
        texts: {},
      }

const draft = ref<Draft>(initial())
const dirty = computed(() => !sameJson(draft.value, initial()))

watch(
  () => props.experiment,
  () => {
    if (!dirty.value) draft.value = initial()
  },
  { deep: true }
)

watch(
  () => draft.value.layout,
  (layout) => {
    const allowed = POSITIONS[layout] ?? []
    if (!allowed.includes(draft.value.position)) draft.value.position = allowed[0] ?? 'center'
  }
)

const preview = useReactiveQuery('projects.preview', () => ({ projectId: props.project.id }))
const locale = ref(props.project.defaultLocale)
const width = ref<'full' | 'phone'>('full')
const guardrails = ref<string[]>([])
const blocking = computed(() => guardrails.value.length > 0 && props.project.css.trim() !== '')

const set = (values: Record<string, string | null | undefined>): Record<string, string> =>
  Object.fromEntries(
    Object.entries(values).filter(
      (entry): entry is [string, string] => typeof entry[1] === 'string' && entry[1].trim() !== ''
    )
  )

/** The tokens that are set, as the published config carries them, the dark colours nested. */
const setTokens = ({ dark, ...tokens }: App.Data.ThemeTokensData) => {
  const colors = set(dark ?? {})
  return { ...set(tokens), ...(Object.keys(colors).length > 0 && { dark: colors }) }
}

const main = computed(() => preview.data.value?.locales[locale.value] ?? null)

const previewConfig = computed(() => {
  const config = preview.data.value?.config
  if (!config) return null
  return {
    ...config,
    theme: {
      layout: draft.value.layout,
      position: draft.value.position,
      tokens: setTokens(draft.value.tokens),
      css: props.project.css,
    },
  } as typeof config
})

const previewTexts = computed(() => {
  if (!main.value) return null
  const overrides = set(draft.value.texts[locale.value] ?? {})
  return {
    ...main.value,
    banner: {
      ...main.value.banner,
      ...Object.fromEntries(
        Object.entries(overrides).map(([path, value]) => [path.replace('banner.', ''), value])
      ),
    },
  }
})

const setToken = (name: keyof Tokens, value: string | number) => {
  const text = String(value).trim().toLowerCase()
  draft.value.tokens = { ...draft.value.tokens, [name]: text === '' ? null : text }
}

const setText = (key: (typeof TEXTS)[number], value: string | number) => {
  draft.value.texts = {
    ...draft.value.texts,
    [locale.value]: { ...draft.value.texts[locale.value], [`banner.${key}`]: String(value) },
  }
}

const save = useReactiveMutation('experiments.save', { onSuccess: () => emit('saved') })

const fieldError = (field: string): string | undefined =>
  save.error.value instanceof ValidationError ? save.error.value.first(field) : undefined

useUnsavedChanges(() => dirty.value)

const submit = () =>
  save.mutate({
    projectId: props.project.id,
    split: draft.value.split,
    layout: draft.value.layout,
    position: draft.value.position,
    tokens: draft.value.tokens,
    texts: Object.fromEntries(
      Object.entries(draft.value.texts).map(([code, texts]) => [code, set(texts)])
    ),
  })
</script>

<template>
  <div class="grid gap-6 xl:grid-cols-[minmax(0,22rem)_minmax(0,1fr)]">
    <form
      class="grid content-start gap-5"
      @submit.prevent="submit"
    >
      <div class="grid gap-1.5">
        <Label for="experiment-split">{{ t('experiments.split') }}</Label>
        <div class="flex items-center gap-2">
          <Input
            id="experiment-split"
            v-model.number="draft.split"
            type="number"
            min="10"
            max="90"
            step="5"
            class="w-24 tabular-nums"
          />
          <span class="text-sm text-muted">%</span>
        </div>
        <p class="text-xs text-muted">{{ t('experiments.splitHint') }}</p>
        <p
          v-if="fieldError('split')"
          class="text-xs text-destructive"
        >
          {{ fieldError('split') }}
        </p>
      </div>

      <fieldset class="grid gap-3">
        <legend class="mb-1 text-sm font-medium text-primary">{{ t('experiments.look') }}</legend>
        <p class="text-sm text-muted">{{ t('experiments.lookHint') }}</p>
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-1">
          <SelectField
            id="experiment-layout"
            v-model="draft.layout"
            name="layout"
            :label="t('projects.theme.layout')"
            :options="
              Object.keys(POSITIONS).map((layout) => ({
                value: layout,
                label: t(`projects.theme.layouts.${layout}`),
              }))
            "
          />
          <SelectField
            id="experiment-position"
            v-model="draft.position"
            name="position"
            :label="t('projects.theme.position')"
            :error="fieldError('position')"
            :options="
              (POSITIONS[draft.layout] ?? []).map((position) => ({
                value: position,
                label: t(`projects.theme.positions.${position}`),
              }))
            "
          />
        </div>
        <div
          v-for="name in COLORS"
          :key="name"
          class="grid gap-1"
        >
          <div class="grid grid-cols-[6.5rem_2.25rem_minmax(0,1fr)] items-center gap-2">
            <Label :for="`experiment-token-${name}`">{{
              t(`projects.theme.tokens.${name}`)
            }}</Label>
            <input
              type="color"
              class="size-9 cursor-pointer rounded-control border border-input-border bg-input p-1"
              :value="
                /^#[0-9a-f]{6}$/.test(draft.tokens[name] ?? '') ? draft.tokens[name] : '#ffffff'
              "
              :aria-label="t(`projects.theme.tokens.${name}`)"
              @input="(event) => setToken(name, (event.target as HTMLInputElement).value)"
            />
            <Input
              :id="`experiment-token-${name}`"
              :model-value="draft.tokens[name] ?? ''"
              class="font-mono text-sm"
              :placeholder="t('projects.theme.default')"
              @update:model-value="(value) => setToken(name, value)"
            />
          </div>
          <p
            v-if="fieldError(`tokens.${name}`)"
            class="text-xs text-destructive"
          >
            {{ fieldError(`tokens.${name}`) }}
          </p>
        </div>
        <div
          v-for="name in OTHER"
          :key="name"
          class="grid gap-1"
        >
          <div class="grid grid-cols-[6.5rem_minmax(0,1fr)] items-center gap-2">
            <Label :for="`experiment-token-${name}`">{{
              t(`projects.theme.tokens.${name}`)
            }}</Label>
            <Input
              :id="`experiment-token-${name}`"
              :model-value="draft.tokens[name] ?? ''"
              class="font-mono text-sm"
              :placeholder="t('projects.theme.default')"
              @update:model-value="(value) => setToken(name, value)"
            />
          </div>
          <p
            v-if="fieldError(`tokens.${name}`)"
            class="text-xs text-destructive"
          >
            {{ fieldError(`tokens.${name}`) }}
          </p>
        </div>
        <p
          v-if="fieldError('css')"
          class="text-xs text-destructive"
        >
          {{ fieldError('css') }}
        </p>
      </fieldset>

      <fieldset class="grid gap-3">
        <legend class="mb-1 text-sm font-medium text-primary">{{ t('experiments.texts') }}</legend>
        <p class="text-sm text-muted">{{ t('experiments.textsHint') }}</p>
        <div
          v-for="key in TEXTS"
          :key="key"
          class="grid gap-1.5"
        >
          <Label :for="`experiment-text-${key}`">{{ t(`projects.texts.keys.${key}`) }}</Label>
          <Textarea
            v-if="key === 'description'"
            :id="`experiment-text-${key}`"
            :model-value="draft.texts[locale]?.[`banner.${key}`] ?? ''"
            :rows="4"
            :placeholder="main?.banner[key] ?? ''"
            @update:model-value="(value) => setText(key, value)"
          />
          <Input
            v-else
            :id="`experiment-text-${key}`"
            :model-value="draft.texts[locale]?.[`banner.${key}`] ?? ''"
            :placeholder="main?.banner[key] ?? ''"
            @update:model-value="(value) => setText(key, value)"
          />
          <p
            v-if="fieldError(`texts.${locale}.banner.${key}`)"
            class="text-xs text-destructive"
          >
            {{ fieldError(`texts.${locale}.banner.${key}`) }}
          </p>
        </div>
      </fieldset>

      <ul
        v-if="guardrails.length > 0"
        class="grid gap-1 rounded-control border px-3 py-2.5 text-sm text-primary"
        :class="
          blocking ? 'border-destructive/30 bg-destructive/8' : 'border-warning/30 bg-warning/8'
        "
      >
        <li
          v-for="problem in guardrails"
          :key="problem"
        >
          {{ t(problem) }}
        </li>
        <li
          v-if="!blocking"
          class="text-muted"
        >
          {{ t('projects.theme.guardrails.runtime') }}
        </li>
      </ul>

      <div class="flex justify-end gap-2">
        <Button
          variant="primary"
          type="submit"
          :loading="save.isPending.value"
          :disabled="(experiment !== null && !dirty) || blocking"
        >
          {{ t('experiments.save') }}
        </Button>
      </div>
    </form>

    <div class="grid content-start gap-3 xl:sticky xl:top-shell-gutter">
      <div class="flex flex-wrap items-center justify-end gap-2">
        <Tabs
          v-if="project.locales.length > 1"
          v-model="locale"
        >
          <TabsList>
            <TabsTrigger
              v-for="code in project.locales"
              :key="code"
              :value="code"
            >
              {{ code.toUpperCase() }}
            </TabsTrigger>
          </TabsList>
        </Tabs>
        <Tabs v-model="width">
          <TabsList>
            <TabsTrigger value="full">{{ t('projects.theme.desktop') }}</TabsTrigger>
            <TabsTrigger value="phone">{{ t('projects.theme.phone') }}</TabsTrigger>
          </TabsList>
        </Tabs>
      </div>
      <BannerPreview
        v-if="previewConfig && previewTexts"
        :config="previewConfig"
        :texts="previewTexts"
        layer="banner"
        :width="width"
        @guardrails="(problems) => (guardrails = problems)"
      />
      <div
        v-else
        class="h-[35.5rem] rounded-panel border border-panel-border bg-sidebar"
      />
    </div>
  </div>
</template>
