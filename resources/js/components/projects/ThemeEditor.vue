<script setup lang="ts">
import { type ConflictError, ValidationError } from '@kit/reactive-vue'

import Icon from '~/components/Icon.vue'
import BannerPreview from '~/components/projects/BannerPreview.vue'
import EditorBar from '~/components/projects/EditorBar.vue'
import ThemeColorField from '~/components/projects/ThemeColorField.vue'
import { SelectField } from '~/components/ui/form'
import { Input } from '~/components/ui/input'
import { Label } from '~/components/ui/label'
import { Tabs, TabsList, TabsTrigger } from '~/components/ui/tabs'
import { Textarea } from '~/components/ui/textarea'
import { useColorMode } from '~/composables/useColorMode'
import { useProjectAccess } from '~/composables/useProjectAccess'
import { useUnsavedChanges } from '~/composables/useUnsavedChanges'
import { useReactiveForm, useReactiveMutation, useReactiveQuery } from '~/lib/reactive'
import { sameJson } from '~/lib/same-json'
import { useI18n } from '~/plugins/i18n'

/**
 * A look preset, layout, position, tokens, custom CSS and the settings
 * button, with the real banner beside them. The server enforces contrast and what custom CSS may
 * do; the preview checks that custom CSS keeps Reject all and Accept all
 * equal, and saving waits until it does. A theme change never asks visitors
 * again.
 */
const props = defineProps<{ project: App.Data.ProjectData }>()

const { t } = useI18n()
const access = useProjectAccess(() => props.project)

const POSITIONS = {
  bar: ['bottom', 'top'],
  box: ['bottom-right', 'bottom-left', 'top-right', 'top-left', 'center'],
  modal: ['center'],
  inline: ['center'],
} as const satisfies Record<string, readonly string[]>
type Layout = keyof typeof POSITIONS
const LAYOUTS = Object.keys(POSITIONS) as Layout[]
const isLayout = (value: string): value is Layout => value in POSITIONS

const COLORS = ['background', 'text', 'primary', 'secondary', 'border'] as const
const OTHER = ['font', 'radius', 'spacing', 'shadow'] as const

type Tokens = App.Data.ThemeTokensData
type Colors = App.Data.ThemeColorsData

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
  outline: 'shadow-[inset_0_0_0_1.5px_currentColor]',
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

const isTokens = (value: unknown): value is Tokens =>
  typeof value === 'object' && value !== null && 'buttons' in value

/** Tokens compare by what is set: an unset colour is the same as none, however it is spelled. */
const sameTheme = (a: unknown, b: unknown) =>
  sameJson(isTokens(a) ? set(a) : a, isTokens(b) ? set(b) : b)

const form = useReactiveForm(() => props.project, {
  fields: ['layout', 'position', 'tokens', 'css', 'settingsButton'],
  equals: sameTheme,
})
const theme = form.fields

const positions = computed<readonly string[]>(() =>
  isLayout(theme.layout) ? POSITIONS[theme.layout] : []
)

const pickLayout = (layout: Layout) => {
  theme.layout = layout
  if (!positions.value.includes(theme.position)) theme.position = POSITIONS[layout][0]
}

const preview = useReactiveQuery('projects.preview', () => ({ projectId: props.project.id }))
const locale = ref(props.project.defaultLocale)
const layer = ref<'banner' | 'settings'>('banner')
const width = ref<'full' | 'phone'>('full')
const { isDark } = useColorMode()
const scheme = ref<'light' | 'dark'>(isDark.value ? 'dark' : 'light')
const guardrails = ref<string[]>([])
// Without custom CSS a difference is the runtime's own layout, which this
// theme cannot fix: it is shown, but only custom CSS that breaks the rule
// stops a save.
const blocking = computed(() => guardrails.value.length > 0 && theme.css.trim() !== '')

const activePreset = computed(() =>
  (Object.keys(PRESETS) as Preset[]).find((preset) =>
    sameJson(set(withPreset(theme.tokens, preset)), set(theme.tokens))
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
      layout: theme.layout,
      position: theme.position,
      tokens: set(previewing.value ? withPreset(theme.tokens, previewing.value) : theme.tokens),
      css: theme.css,
    },
  } as typeof config
})
const previewTexts = computed(() => preview.data.value?.locales[locale.value] ?? null)

const save = useReactiveMutation('projects.updateTheme', {
  onSuccess: (project) => form.apply(project),
  onConflict: (error: ConflictError<App.Data.ProjectData>) => form.apply(error.current),
})

const fieldError = (field: string): string | undefined =>
  save.error.value instanceof ValidationError ? save.error.value.first(field) : undefined

useUnsavedChanges(() => form.isDirty.value)

const clean = (value: string | number | null): string | null => {
  const text = String(value ?? '')
    .trim()
    .toLowerCase()
  return text === '' ? null : text
}

const setToken = (
  name: Exclude<keyof Tokens, 'dark' | 'buttons'>,
  value: string | number | null
) => {
  theme.tokens = { ...theme.tokens, [name]: clean(value) }
}

const setDark = (name: keyof Colors, value: string | number | null) => {
  theme.tokens = {
    ...theme.tokens,
    dark: { ...EMPTY_COLORS, ...theme.tokens.dark, [name]: clean(value) },
  }
}

/** Where the button that reopens the settings sits after a choice, or none. */
const SETTINGS_BUTTON = ['bottom-left', 'bottom-right'] as const
const isCorner = (value: unknown): value is (typeof SETTINGS_BUTTON)[number] =>
  SETTINGS_BUTTON.some((corner) => corner === value)
const settingsButtonOptions = computed(() => [
  { value: 'off', label: t('projects.theme.settingsButtonOff') },
  ...SETTINGS_BUTTON.map((corner) => ({
    value: corner,
    label: t(`projects.theme.positions.${corner}`),
  })),
])

const pickPreset = (preset: Preset) => {
  theme.tokens = withPreset(theme.tokens, preset)
}

// The groups a project already uses start open. Read once: a group must not
// close under the person who just emptied its last field.
const startsOpen = {
  dark: Object.keys(filled(theme.tokens.dark ?? {})).length > 0,
  shape: OTHER.some((name) => (theme.tokens[name] ?? '') !== ''),
  css: theme.css.trim() !== '',
}

const submit = () => {
  if (!form.base.value || blocking.value) return
  save.mutate({ id: props.project.id, version: form.base.value.version, ...form.values() })
}

/** Where the banner sits on the stand-in page of a layout or position button. */
const shape = (layout: string, position: string): string => {
  if (layout === 'bar') return `inset-x-0 h-2 ${position === 'top' ? 'top-0' : 'bottom-0'}`
  if (layout === 'modal') return 'top-1/2 left-1/2 h-4.5 w-8 -translate-1/2 rounded-[2px]'
  if (layout === 'inline') return 'inset-x-1.5 top-1/2 h-3 -translate-y-1/2 rounded-[2px]'
  const corner =
    position === 'center'
      ? 'top-1/2 left-1/2 -translate-1/2'
      : `${position.startsWith('top') ? 'top-1' : 'bottom-1'} ${position.endsWith('left') ? 'left-1' : 'right-1'}`
  return `h-3 w-4.5 rounded-[2px] ${corner}`
}

const GROUP =
  'group rounded-panel border border-panel-border bg-panel [&[open]>summary_svg]:rotate-180'
const SUMMARY =
  'flex min-h-13 cursor-pointer list-none items-center justify-between gap-3 rounded-panel py-2 pr-3.5 pl-4.5 text-base font-semibold text-primary select-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring [&::-webkit-details-marker]:hidden'
const PICK =
  'cursor-pointer rounded-control text-primary transition-colors duration-100 hover:bg-fill focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-default disabled:hover:bg-transparent aria-pressed:bg-fill aria-pressed:shadow-[inset_0_0_0_1px_var(--color-border-strong)]'
</script>

<template>
  <form
    class="grid gap-3 xl:grid-cols-[minmax(0,23rem)_minmax(0,1fr)] xl:items-start"
    @submit.prevent="submit"
  >
    <div class="grid content-start gap-3 max-xl:order-last">
      <section class="grid gap-5 rounded-panel border border-panel-border bg-panel p-4.5">
        <fieldset class="grid gap-2.5">
          <legend class="mb-2 text-base font-semibold text-primary select-none">
            {{ t('projects.theme.presets') }}
          </legend>
          <div class="grid grid-cols-3 gap-2">
            <button
              v-for="(_, preset) in PRESETS"
              :key="preset"
              type="button"
              class="grid justify-items-start gap-2 px-3 py-2.5 text-left shadow-[inset_0_0_0_1px_var(--color-border)]"
              :class="PICK"
              :aria-pressed="activePreset === preset"
              :disabled="!access.canEdit.value"
              :data-preset="preset"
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
              <span class="text-sm font-medium">{{
                t(`projects.theme.presetNames.${preset}`)
              }}</span>
            </button>
          </div>
        </fieldset>

        <fieldset class="grid gap-2.5 border-t border-border pt-4">
          <legend class="sr-only">{{ t('projects.theme.layout') }}</legend>
          <p
            class="text-sm font-medium text-muted select-none"
            aria-hidden="true"
          >
            {{ t('projects.theme.layout') }}
          </p>
          <div class="grid grid-cols-4 gap-2">
            <button
              v-for="layout in LAYOUTS"
              :key="layout"
              type="button"
              class="grid justify-items-center gap-1.5 px-1 py-2"
              :class="PICK"
              :aria-pressed="theme.layout === layout"
              :disabled="!access.canEdit.value"
              :data-layout="layout"
              @click="pickLayout(layout)"
            >
              <span
                class="relative h-9 w-13 overflow-hidden rounded-[3px] bg-border-strong/50"
                aria-hidden="true"
              >
                <span
                  class="absolute bg-current"
                  :class="shape(layout, POSITIONS[layout][0])"
                />
              </span>
              <span class="text-sm font-medium">{{ t(`projects.theme.layouts.${layout}`) }}</span>
            </button>
          </div>
          <p
            v-if="fieldError('layout')"
            class="text-sm text-destructive"
          >
            {{ fieldError('layout') }}
          </p>
        </fieldset>

        <fieldset
          v-if="positions.length > 1"
          class="grid gap-2.5"
        >
          <legend class="sr-only">{{ t('projects.theme.position') }}</legend>
          <p
            class="text-sm font-medium text-muted select-none"
            aria-hidden="true"
          >
            {{ t('projects.theme.position') }}
            <span class="font-normal">· {{ t(`projects.theme.positions.${theme.position}`) }}</span>
          </p>
          <div class="flex flex-wrap gap-2">
            <button
              v-for="position in positions"
              :key="position"
              type="button"
              class="p-1.5"
              :class="PICK"
              :aria-pressed="theme.position === position"
              :aria-label="t(`projects.theme.positions.${position}`)"
              :title="t(`projects.theme.positions.${position}`)"
              :disabled="!access.canEdit.value"
              :data-position="position"
              @click="theme.position = position"
            >
              <span
                class="relative block h-8 w-11 overflow-hidden rounded-[3px] bg-border-strong/50"
                aria-hidden="true"
              >
                <span
                  class="absolute bg-current"
                  :class="shape(theme.layout, position)"
                />
              </span>
            </button>
          </div>
          <p
            v-if="fieldError('position')"
            class="text-sm text-destructive"
          >
            {{ fieldError('position') }}
          </p>
        </fieldset>
      </section>

      <details
        :class="GROUP"
        open
      >
        <summary :class="SUMMARY">
          {{ t('projects.theme.colors') }}
          <Icon
            name="lucide:chevron-down"
            class="text-muted transition-transform duration-100 motion-reduce:transition-none"
          />
        </summary>
        <div class="grid gap-3 px-4.5 pb-4.5">
          <p class="text-sm text-pretty text-muted">{{ t('projects.theme.colorsHint') }}</p>
          <ThemeColorField
            v-for="name in COLORS"
            :id="`token-${name}`"
            :key="name"
            :label="t(`projects.theme.tokens.${name}`)"
            :model-value="theme.tokens[name]"
            :placeholder="t('projects.theme.default')"
            :error="fieldError(`tokens.${name}`)"
            :readonly="!access.canEdit.value"
            @update:model-value="(value) => setToken(name, value)"
          />
        </div>
      </details>

      <details
        :class="GROUP"
        :open="startsOpen.dark"
      >
        <summary :class="SUMMARY">
          {{ t('projects.theme.darkColors') }}
          <Icon
            name="lucide:chevron-down"
            class="text-muted transition-transform duration-100 motion-reduce:transition-none"
          />
        </summary>
        <div class="grid gap-3 px-4.5 pb-4.5">
          <p class="text-sm text-pretty text-muted">{{ t('projects.theme.darkColorsHint') }}</p>
          <ThemeColorField
            v-for="name in COLORS"
            :id="`token-dark-${name}`"
            :key="name"
            dark
            :label="t(`projects.theme.tokens.${name}`)"
            :model-value="theme.tokens.dark?.[name] ?? null"
            :placeholder="theme.tokens[name] ?? t('projects.theme.default')"
            :error="fieldError(`tokens.dark.${name}`)"
            :readonly="!access.canEdit.value"
            @update:model-value="(value) => setDark(name, value)"
          />
        </div>
      </details>

      <details
        :class="GROUP"
        :open="startsOpen.shape"
      >
        <summary :class="SUMMARY">
          {{ t('projects.theme.shape') }}
          <Icon
            name="lucide:chevron-down"
            class="text-muted transition-transform duration-100 motion-reduce:transition-none"
          />
        </summary>
        <div class="grid gap-3 px-4.5 pb-4.5">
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
              class="text-sm text-destructive"
            >
              {{ fieldError(`tokens.${name}`) }}
            </p>
          </div>
        </div>
      </details>

      <details
        :class="GROUP"
        :open="startsOpen.css"
      >
        <summary :class="SUMMARY">
          {{ t('projects.theme.css') }}
          <Icon
            name="lucide:chevron-down"
            class="text-muted transition-transform duration-100 motion-reduce:transition-none"
          />
        </summary>
        <div class="grid gap-1.5 px-4.5 pb-4.5">
          <Textarea
            id="theme-css"
            v-model="theme.css"
            :rows="5"
            class="font-mono text-sm"
            placeholder=".title { letter-spacing: 0; }"
            :aria-label="t('projects.theme.css')"
            :readonly="!access.canEdit.value"
          />
          <p class="text-sm text-muted">{{ t('projects.theme.cssHint') }}</p>
          <p
            v-if="fieldError('css')"
            class="text-sm text-destructive"
          >
            {{ fieldError('css') }}
          </p>
        </div>
      </details>

      <section
        class="grid gap-2 rounded-panel border border-panel-border bg-panel p-4.5"
        data-settings-button
      >
        <SelectField
          id="theme-settings-button"
          :model-value="theme.settingsButton ?? 'off'"
          name="settingsButton"
          :label="t('projects.theme.settingsButton')"
          :description="t('projects.theme.settingsButtonHint')"
          :error="fieldError('settingsButton')"
          :disabled="!access.canEdit.value"
          :options="settingsButtonOptions"
          @update:model-value="(value) => (theme.settingsButton = isCorner(value) ? value : null)"
        />
      </section>

      <ul
        v-if="guardrails.length > 0"
        class="grid gap-1 rounded-control border px-3 py-2.5 text-sm text-primary"
        :class="
          blocking ? 'border-destructive/30 bg-destructive/8' : 'border-warning/30 bg-warning/8'
        "
        data-guardrails
      >
        <li
          v-for="problem in guardrails"
          :key="problem"
        >
          {{ t(problem) }}
        </li>
        <li
          v-if="!blocking"
          class="text-primary/72"
        >
          {{ t('projects.theme.guardrails.runtime') }}
        </li>
      </ul>

      <EditorBar
        v-if="access.canEdit.value"
        :dirty="form.isDirty.value"
        :saving="save.isPending.value"
        :conflicts="form.conflicts.value.length"
        :blocked="blocking ? t('projects.theme.guardrails.blocked') : undefined"
        :label="t('projects.theme.save')"
        @save="submit"
        @reset="form.reset()"
      />
    </div>

    <div class="grid content-start gap-3 xl:sticky xl:top-shell-gutter">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <Tabs v-model="layer">
          <TabsList :aria-label="t('projects.theme.previewLayer')">
            <TabsTrigger value="banner">{{ t('projects.theme.firstLayer') }}</TabsTrigger>
            <TabsTrigger value="settings">{{ t('projects.theme.settingsLayer') }}</TabsTrigger>
          </TabsList>
        </Tabs>
        <div class="flex flex-wrap items-center gap-2">
          <div
            v-if="project.locales.length > 1"
            class="w-40"
          >
            <label
              for="theme-preview-locale"
              class="sr-only"
              >{{ t('projects.theme.previewLocale') }}</label
            >
            <SelectField
              id="theme-preview-locale"
              v-model="locale"
              name="preview-locale"
              :options="
                project.locales.map((code) => ({
                  value: code,
                  label: t(`projects.locales.${code}`),
                }))
              "
            />
          </div>
          <Tabs v-model="scheme">
            <TabsList :aria-label="t('projects.theme.previewScheme')">
              <TabsTrigger
                value="light"
                :aria-label="t('colorMode.light')"
                :title="t('colorMode.light')"
              >
                <Icon name="lucide:sun" />
              </TabsTrigger>
              <TabsTrigger
                value="dark"
                :aria-label="t('colorMode.dark')"
                :title="t('colorMode.dark')"
              >
                <Icon name="lucide:moon" />
              </TabsTrigger>
            </TabsList>
          </Tabs>
          <Tabs v-model="width">
            <TabsList :aria-label="t('projects.theme.previewWidth')">
              <TabsTrigger
                value="full"
                :aria-label="t('projects.theme.desktop')"
                :title="t('projects.theme.desktop')"
              >
                <Icon name="lucide:monitor" />
              </TabsTrigger>
              <TabsTrigger
                value="phone"
                :aria-label="t('projects.theme.phone')"
                :title="t('projects.theme.phone')"
              >
                <Icon name="lucide:smartphone" />
              </TabsTrigger>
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
        :scheme="scheme"
        @guardrails="(problems) => (guardrails = problems)"
      />
      <div
        v-else-if="preview.isError.value"
        class="grid h-[min(35.5rem,70dvh)] place-items-center rounded-panel border border-panel-border bg-sidebar px-6 text-center text-muted"
      >
        {{ t('projects.theme.previewError') }}
      </div>
      <div
        v-else
        class="h-[calc(min(34rem,70dvh)+1.625rem)] animate-pulse rounded-panel border border-panel-border bg-sidebar motion-reduce:animate-none"
        aria-busy="true"
      />
    </div>
  </form>
</template>
