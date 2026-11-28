<script setup lang="ts">
import { type ConflictError, ValidationError } from '@kit/reactive-vue'

import BannerPreview from '~/components/projects/BannerPreview.vue'
import { Button } from '~/components/ui/button'
import { SelectField } from '~/components/ui/form'
import { Input } from '~/components/ui/input'
import { Label } from '~/components/ui/label'
import { Tabs, TabsList, TabsTrigger } from '~/components/ui/tabs'
import { Textarea } from '~/components/ui/textarea'
import { useProjectAccess } from '~/composables/useProjectAccess'
import { useUnsavedChanges } from '~/composables/useUnsavedChanges'
import { useReactiveMutation, useReactiveQuery } from '~/lib/reactive'
import { sameJson } from '~/lib/same-json'
import { useI18n } from '~/plugins/i18n'

/**
 * Layout, position, a look preset, tokens and custom CSS, with the real
 * banner beside them. The server enforces contrast and what custom CSS may
 * do; the preview checks that custom CSS keeps Reject all and Accept all
 * equal, and saving waits until it does. A theme change never asks visitors
 * again.
 */
const props = defineProps<{ project: App.Data.ProjectData }>()

const { t } = useI18n()
const access = useProjectAccess(() => props.project)

const POSITIONS: Record<string, string[]> = {
  bar: ['bottom', 'top'],
  box: ['bottom-right', 'bottom-left', 'top-right', 'top-left', 'center'],
  modal: ['center'],
  inline: ['center'],
}
const COLORS = ['background', 'text', 'primary', 'secondary', 'border'] as const
const OTHER = ['font', 'radius', 'spacing', 'shadow'] as const

type Tokens = App.Data.ThemeTokensData
type Colors = App.Data.ThemeColorsData
type Theme = { layout: string; position: string; tokens: Tokens; css: string }

/**
 * The three looks Mike rated equally (docs/design.md). A preset sets the
 * button style and the primary colour in light and dark; every other token
 * stays as it is.
 */
const PRESETS = {
  ink: { buttons: null, primary: null, dark: null },
  outline: { buttons: 'outline', primary: null, dark: null },
  accent: { buttons: null, primary: '#0f6b5c', dark: '#63c7b2' },
} as const satisfies Record<
  string,
  { buttons: Tokens['buttons']; primary: string | null; dark: string | null }
>
type Preset = keyof typeof PRESETS
const SWATCHES: Record<Preset, string> = {
  ink: 'bg-current',
  outline: 'border-2 border-current',
  accent: 'bg-[#0f6b5c] dark:bg-[#63c7b2]',
}

const EMPTY_COLORS: Colors = {
  background: null,
  text: null,
  primary: null,
  secondary: null,
  border: null,
}

const withPreset = (tokens: Tokens, preset: Preset): Tokens => {
  const { buttons, primary, dark } = PRESETS[preset]
  return { ...tokens, buttons, primary, dark: { ...EMPTY_COLORS, ...tokens.dark, primary: dark } }
}

const fromProject = (project: App.Data.ProjectData): Theme => ({
  layout: project.layout,
  position: project.position,
  tokens: { ...project.tokens },
  css: project.css,
})

const theme = ref<Theme>(fromProject(props.project))
const dirty = computed(() => !sameJson(theme.value, fromProject(props.project)))

watch(
  () => props.project,
  (project) => {
    if (!dirty.value) theme.value = fromProject(project)
  },
  { deep: true }
)

watch(
  () => theme.value.layout,
  (layout) => {
    const allowed = POSITIONS[layout] ?? []
    if (!allowed.includes(theme.value.position)) theme.value.position = allowed[0] ?? 'center'
  }
)

const preview = useReactiveQuery('projects.preview', () => ({ projectId: props.project.id }))
const locale = ref(props.project.defaultLocale)
const layer = ref<'banner' | 'settings'>('banner')
const width = ref<'full' | 'phone'>('full')
const guardrails = ref<string[]>([])
// Without custom CSS a difference is the runtime's own layout, which this
// theme cannot fix: it is shown, but only custom CSS that breaks the rule
// stops a save.
const blocking = computed(() => guardrails.value.length > 0 && theme.value.css.trim() !== '')

const filled = (values: Partial<Colors> | Omit<Tokens, 'dark'>): Record<string, string> =>
  Object.fromEntries(
    Object.entries(values).filter(
      (entry): entry is [string, string] => typeof entry[1] === 'string' && entry[1] !== ''
    )
  )

/** The tokens that are set, as the published config carries them. */
const set = ({ dark, ...tokens }: Tokens) => {
  const colors = filled(dark ?? {})
  return { ...filled(tokens), ...(Object.keys(colors).length > 0 && { dark: colors }) }
}

const activePreset = computed(() =>
  (Object.keys(PRESETS) as Preset[]).find((preset) =>
    sameJson(set(withPreset(theme.value.tokens, preset)), set(theme.value.tokens))
  )
)
// The preset under the pointer or focus, shown in the preview before it is picked.
const previewing = ref<Preset | null>(null)

const previewConfig = computed(() => {
  const config = preview.data.value?.config
  if (!config) return null
  return {
    ...config,
    theme: {
      layout: theme.value.layout,
      position: theme.value.position,
      tokens: set(
        previewing.value ? withPreset(theme.value.tokens, previewing.value) : theme.value.tokens
      ),
      css: theme.value.css,
    },
  } as typeof config
})
const previewTexts = computed(() => preview.data.value?.locales[locale.value] ?? null)

const save = useReactiveMutation('projects.updateTheme', {
  onConflict: (error: ConflictError<App.Data.ProjectData>) => {
    theme.value = { ...fromProject(error.current), ...theme.value }
  },
})

const fieldError = (field: string): string | undefined =>
  save.error.value instanceof ValidationError ? save.error.value.first(field) : undefined

useUnsavedChanges(() => dirty.value)

const clean = (value: string | number): string | null => {
  const text = String(value).trim().toLowerCase()
  return text === '' ? null : text
}

const setToken = (name: Exclude<keyof Tokens, 'dark' | 'buttons'>, value: string | number) => {
  theme.value.tokens = { ...theme.value.tokens, [name]: clean(value) }
}

const setDark = (name: keyof Colors, value: string | number) => {
  theme.value.tokens = {
    ...theme.value.tokens,
    dark: { ...EMPTY_COLORS, ...theme.value.tokens.dark, [name]: clean(value) },
  }
}

const pickPreset = (preset: Preset) => {
  theme.value.tokens = withPreset(theme.value.tokens, preset)
}

const submit = () =>
  save.mutate({
    id: props.project.id,
    version: props.project.version,
    layout: theme.value.layout,
    position: theme.value.position,
    tokens: theme.value.tokens,
    css: theme.value.css,
  })
</script>

<template>
  <div class="grid gap-6 xl:grid-cols-[minmax(0,22rem)_minmax(0,1fr)]">
    <form
      class="grid content-start gap-5"
      @submit.prevent="submit"
    >
      <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-1">
        <SelectField
          id="theme-layout"
          v-model="theme.layout"
          name="layout"
          :label="t('projects.theme.layout')"
          :disabled="!access.canEdit.value"
          :options="
            Object.keys(POSITIONS).map((layout) => ({
              value: layout,
              label: t(`projects.theme.layouts.${layout}`),
            }))
          "
        />
        <SelectField
          id="theme-position"
          v-model="theme.position"
          name="position"
          :label="t('projects.theme.position')"
          :error="fieldError('position')"
          :disabled="!access.canEdit.value"
          :options="
            (POSITIONS[theme.layout] ?? []).map((position) => ({
              value: position,
              label: t(`projects.theme.positions.${position}`),
            }))
          "
        />
      </div>

      <fieldset class="grid gap-2">
        <legend class="mb-1 text-sm font-medium text-primary">
          {{ t('projects.theme.presets') }}
        </legend>
        <div class="grid grid-cols-3 gap-2">
          <button
            v-for="(_, preset) in PRESETS"
            :key="preset"
            type="button"
            class="grid justify-items-start gap-2 rounded-control border border-border px-3 py-2.5 text-left text-primary transition-colors duration-100 hover:bg-fill focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-default aria-pressed:border-border-strong aria-pressed:bg-fill"
            :aria-pressed="activePreset === preset"
            :disabled="!access.canEdit.value"
            @click="pickPreset(preset)"
            @mouseenter="previewing = preset"
            @mouseleave="previewing = null"
            @focus="previewing = preset"
            @blur="previewing = null"
          >
            <span
              class="flex w-full gap-1"
              aria-hidden="true"
            >
              <span
                v-for="side in 2"
                :key="side"
                class="h-3 flex-1 rounded-[3px]"
                :class="SWATCHES[preset]"
              />
            </span>
            <span class="text-sm font-medium">{{ t(`projects.theme.presetNames.${preset}`) }}</span>
          </button>
        </div>
        <p class="text-sm text-muted">{{ t('projects.theme.presetsHint') }}</p>
      </fieldset>

      <fieldset class="grid gap-3">
        <legend class="mb-1 text-sm font-medium text-primary">
          {{ t('projects.theme.colors') }}
        </legend>
        <p class="text-sm text-muted">{{ t('projects.theme.colorsHint') }}</p>
        <div
          v-for="name in COLORS"
          :key="name"
          class="grid gap-1"
        >
          <div class="grid grid-cols-[6.5rem_2.25rem_minmax(0,1fr)] items-center gap-2">
            <Label :for="`token-${name}`">{{ t(`projects.theme.tokens.${name}`) }}</Label>
            <input
              type="color"
              class="size-9 cursor-pointer rounded-control border border-input-border bg-input p-1 disabled:cursor-default"
              :value="
                /^#[0-9a-f]{6}$/.test(theme.tokens[name] ?? '') ? theme.tokens[name] : '#ffffff'
              "
              :aria-label="t(`projects.theme.tokens.${name}`)"
              :disabled="!access.canEdit.value"
              @input="(event) => setToken(name, (event.target as HTMLInputElement).value)"
            />
            <Input
              :id="`token-${name}`"
              :model-value="theme.tokens[name] ?? ''"
              class="font-mono text-sm"
              :placeholder="t('projects.theme.default')"
              :readonly="!access.canEdit.value"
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
      </fieldset>

      <fieldset class="grid gap-3">
        <legend class="mb-1 text-sm font-medium text-primary">
          {{ t('projects.theme.darkColors') }}
        </legend>
        <p class="text-sm text-muted">{{ t('projects.theme.darkColorsHint') }}</p>
        <div
          v-for="name in COLORS"
          :key="name"
          class="grid gap-1"
        >
          <div class="grid grid-cols-[6.5rem_2.25rem_minmax(0,1fr)] items-center gap-2">
            <Label :for="`token-dark-${name}`">{{ t(`projects.theme.tokens.${name}`) }}</Label>
            <input
              type="color"
              class="size-9 cursor-pointer rounded-control border border-input-border bg-input p-1 disabled:cursor-default"
              :value="
                /^#[0-9a-f]{6}$/.test(theme.tokens.dark?.[name] ?? '')
                  ? theme.tokens.dark?.[name]
                  : '#1b1b1f'
              "
              :aria-label="t(`projects.theme.tokens.${name}`)"
              :disabled="!access.canEdit.value"
              @input="(event) => setDark(name, (event.target as HTMLInputElement).value)"
            />
            <Input
              :id="`token-dark-${name}`"
              :model-value="theme.tokens.dark?.[name] ?? ''"
              class="font-mono text-sm"
              :placeholder="theme.tokens[name] ?? t('projects.theme.default')"
              :readonly="!access.canEdit.value"
              @update:model-value="(value) => setDark(name, value)"
            />
          </div>
          <p
            v-if="fieldError(`tokens.dark.${name}`)"
            class="text-xs text-destructive"
          >
            {{ fieldError(`tokens.dark.${name}`) }}
          </p>
        </div>
      </fieldset>

      <fieldset class="grid gap-3">
        <legend class="mb-1 text-sm font-medium text-primary">
          {{ t('projects.theme.shape') }}
        </legend>
        <div
          v-for="name in OTHER"
          :key="name"
          class="grid gap-1"
        >
          <div class="grid grid-cols-[6.5rem_minmax(0,1fr)] items-center gap-2">
            <Label :for="`token-${name}`">{{ t(`projects.theme.tokens.${name}`) }}</Label>
            <Input
              :id="`token-${name}`"
              :model-value="theme.tokens[name] ?? ''"
              class="font-mono text-sm"
              :placeholder="t('projects.theme.default')"
              :readonly="!access.canEdit.value"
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
      </fieldset>

      <div class="grid gap-1.5">
        <Label for="theme-css">{{ t('projects.theme.css') }}</Label>
        <Textarea
          id="theme-css"
          v-model="theme.css"
          :rows="4"
          class="font-mono text-sm"
          placeholder=".title { letter-spacing: 0; }"
          :readonly="!access.canEdit.value"
        />
        <p class="text-xs text-muted">{{ t('projects.theme.cssHint') }}</p>
        <p
          v-if="fieldError('css')"
          class="text-xs text-destructive"
        >
          {{ fieldError('css') }}
        </p>
      </div>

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

      <div
        v-if="access.canEdit.value"
        class="flex justify-end gap-2"
      >
        <Button
          type="button"
          variant="ghost"
          :disabled="!dirty"
          @click="theme = fromProject(project)"
        >
          {{ t('projects.theme.reset') }}
        </Button>
        <Button
          variant="primary"
          type="submit"
          :loading="save.isPending.value"
          :disabled="!dirty || blocking"
        >
          {{ t('projects.theme.save') }}
        </Button>
      </div>
    </form>

    <div class="grid content-start gap-3 xl:sticky xl:top-shell-gutter">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <Tabs v-model="layer">
          <TabsList>
            <TabsTrigger value="banner">{{ t('projects.theme.firstLayer') }}</TabsTrigger>
            <TabsTrigger value="settings">{{ t('projects.theme.settingsLayer') }}</TabsTrigger>
          </TabsList>
        </Tabs>
        <div class="flex flex-wrap gap-2">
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
      </div>
      <BannerPreview
        v-if="previewConfig && previewTexts"
        :config="previewConfig"
        :texts="previewTexts"
        :layer="layer"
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
