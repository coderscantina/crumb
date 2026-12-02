<script setup lang="ts">
import { type ConflictError, ValidationError } from '@kit/reactive-vue'

import Icon from '~/components/Icon.vue'
import EditorBar from '~/components/projects/EditorBar.vue'
import PreviewPanel from '~/components/projects/PreviewPanel.vue'
import PreviewSheet from '~/components/projects/PreviewSheet.vue'
import PrivacyTriggerField from '~/components/projects/PrivacyTriggerField.vue'
import ThemeColorField from '~/components/projects/ThemeColorField.vue'
import { Input } from '~/components/ui/input'
import { Label } from '~/components/ui/label'
import { Switch } from '~/components/ui/switch'
import { Textarea } from '~/components/ui/textarea'
import { useProjectAccess } from '~/composables/useProjectAccess'
import { useUnsavedChanges } from '~/composables/useUnsavedChanges'
import type { PreviewLayer } from '~/lib/preview-frame'
import { useReactiveForm, useReactiveMutation, useReactiveQuery } from '~/lib/reactive'
import { sameJson } from '~/lib/same-json'
import { settingsIcon } from '~/lib/settings-icon'
import { useI18n } from '~/plugins/i18n'

/**
 * A look preset, layout, position, tokens, custom CSS and the privacy
 * trigger, with the real banner beside them. The server enforces contrast and what custom CSS may
 * do; the preview checks that custom CSS keeps Reject all and Accept all
 * equal, and saving waits until it does. The preview turns to what is being
 * edited: the page after the choice for the way back to the settings, the
 * banner for its look, layout and position. A theme change never asks
 * visitors again.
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
 * The looks a project starts from. A preset sets every token but the spacing,
 * so picking one never leaves colours of another behind. Ink, Outline and
 * Accent are the three Mike rated equally and follow the visitor's light or
 * dark mode; the others fix their palette (docs/design.md).
 */
type Look = Partial<Omit<Tokens, 'spacing' | 'dark'>> & { dark?: Partial<Colors> }

/** Font stacks of fonts the visitor already has: the banner loads none. */
const FONTS = {
  serif: "georgia, 'times new roman', serif",
  mono: "ui-monospace, 'sf mono', menlo, consolas, monospace",
  rounded: "ui-rounded, 'sf pro rounded', 'arial rounded mt bold', system-ui, sans-serif",
} as const

const SHADOWS = {
  soft: '0 2px 12px rgba(20,24,40,.08)',
  deep: '0 24px 48px -12px rgba(0,0,0,.45)',
} as const

const PRESETS = {
  ink: {},
  outline: { buttons: 'outline' },
  accent: { primary: '#0f6b5c', dark: { primary: '#63c7b2' } },
  editorial: {
    background: '#ffffff',
    text: '#1c1a17',
    primary: '#1c1a17',
    border: '#1c1a17',
    font: FONTS.serif,
    radius: '0',
    shadow: 'none',
    buttons: 'outline',
  },
  cloud: {
    background: '#f6f7fb',
    text: '#232736',
    primary: '#4651c8',
    border: '#e3e6f0',
    font: FONTS.rounded,
    radius: '12px',
    shadow: SHADOWS.soft,
  },
  plum: {
    background: '#ffffff',
    text: '#2a1630',
    primary: '#77307f',
    border: '#e6d6ea',
    radius: '8px',
  },
  forest: {
    background: '#f2f6f1',
    text: '#1d3022',
    primary: '#2d6a3e',
    border: '#cfdccf',
    radius: '4px',
    shadow: SHADOWS.soft,
  },
  harbor: {
    background: '#eef4fa',
    text: '#10283f',
    primary: '#1d5fa8',
    border: '#c9d9ea',
    radius: '6px',
  },
  clay: {
    background: '#fbf4ef',
    text: '#3a2117',
    primary: '#a63f1c',
    border: '#e8d3c6',
    font: FONTS.serif,
    radius: '3px',
    shadow: SHADOWS.soft,
  },
  midnight: {
    background: '#101a2c',
    text: '#e4eaf4',
    primary: '#f2c14e',
    border: '#24324a',
    radius: '8px',
    shadow: SHADOWS.deep,
  },
  terminal: {
    background: '#0f1417',
    text: '#d8e3e8',
    primary: '#6fdc9c',
    border: '#26323a',
    font: FONTS.mono,
    radius: '0',
    shadow: 'none',
  },
  contrast: {
    background: '#000000',
    text: '#ffffff',
    primary: '#ffd60a',
    border: '#ffffff',
    radius: '0',
    shadow: 'none',
  },
} as const satisfies Record<string, Look>
type Preset = keyof typeof PRESETS

/** Two bars per preset: its background and its buttons. */
const SWATCHES: Record<Preset, [string, string]> = {
  ink: ['bg-current', 'bg-current'],
  outline: ['shadow-[inset_0_0_0_1.5px_currentColor]', 'shadow-[inset_0_0_0_1.5px_currentColor]'],
  accent: ['bg-[#0f6b5c] dark:bg-[#63c7b2]', 'bg-[#0f6b5c] dark:bg-[#63c7b2]'],
  editorial: [
    'bg-white shadow-[inset_0_0_0_1px_#1c1a17]',
    'shadow-[inset_0_0_0_1.5px_#1c1a17] dark:shadow-[inset_0_0_0_1.5px_#ffffff]',
  ],
  cloud: ['bg-[#f6f7fb] shadow-[inset_0_0_0_1px_#e3e6f0]', 'bg-[#4651c8]'],
  plum: ['bg-white shadow-[inset_0_0_0_1px_#e6d6ea]', 'bg-[#77307f]'],
  forest: ['bg-[#f2f6f1] shadow-[inset_0_0_0_1px_#cfdccf]', 'bg-[#2d6a3e]'],
  harbor: ['bg-[#eef4fa] shadow-[inset_0_0_0_1px_#c9d9ea]', 'bg-[#1d5fa8]'],
  clay: ['bg-[#fbf4ef] shadow-[inset_0_0_0_1px_#e8d3c6]', 'bg-[#a63f1c]'],
  midnight: ['bg-[#101a2c]', 'bg-[#f2c14e]'],
  terminal: ['bg-[#0f1417]', 'bg-[#6fdc9c]'],
  contrast: ['bg-black dark:shadow-[inset_0_0_0_1px_#ffffff]', 'bg-[#ffd60a]'],
}

/**
 * Quick values for the type and shape tokens, beside their fields. `null`
 * is the runtime's default.
 */
const CHOICES = {
  font: { system: null, serif: FONTS.serif, rounded: FONTS.rounded, mono: FONTS.mono },
  radius: { square: '0', soft: '3px', default: null, round: '12px' },
  spacing: { compact: '12px', default: null, airy: '20px' },
  shadow: { none: 'none', soft: SHADOWS.soft, default: null, deep: SHADOWS.deep },
} as const satisfies Record<(typeof OTHER)[number], Record<string, string | null>>

const EMPTY_COLORS: Colors = {
  background: null,
  text: null,
  primary: null,
  secondary: null,
  border: null,
}

const EMPTY_LOOK: Omit<Tokens, 'spacing' | 'dark'> = {
  ...EMPTY_COLORS,
  font: null,
  radius: null,
  shadow: null,
  buttons: null,
}

const withPreset = (tokens: Tokens, preset: Preset): Tokens => {
  const { dark, ...look }: Look = PRESETS[preset]
  return {
    ...EMPTY_LOOK,
    ...look,
    spacing: tokens.spacing,
    dark: { ...EMPTY_COLORS, ...dark },
  }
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
  fields: [
    'layout',
    'position',
    'tokens',
    'css',
    'settingsButton',
    'settingsButtonMargin',
    'settingsButtonIcon',
    'languageSwitcher',
    'serviceSwitches',
  ],
  equals: sameTheme,
})
const theme = form.fields

const positions = computed<readonly string[]>(() =>
  isLayout(theme.layout) ? POSITIONS[theme.layout] : []
)

const layer = ref<PreviewLayer>('banner')
/** Leaves the page after the choice for the banner; the settings layer stays. */
const showBanner = () => {
  if (layer.value === 'after') layer.value = 'banner'
}

const pickLayout = (layout: Layout) => {
  showBanner()
  theme.layout = layout
  if (!positions.value.includes(theme.position)) theme.position = POSITIONS[layout][0]
}

const preview = useReactiveQuery('projects.preview', () => ({ projectId: props.project.id }))
const locale = ref(props.project.defaultLocale)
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

/** Where the button sits. A TCF project has one whatever the theme says (docs/tcf.md, C14). */
const buttonPlace = computed(() => {
  const trigger = theme.settingsButton
  if (trigger !== null && trigger !== 'link') return trigger
  return preview.data.value?.config.tcf ? 'bottom-left' : null
})
const wayBack = computed(() =>
  buttonPlace.value ? 'button' : theme.settingsButton === 'link' ? 'link' : 'none'
)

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
      ...(theme.languageSwitcher && { languageSwitcher: true }),
      ...(!theme.serviceSwitches && { serviceSwitches: false }),
      ...(buttonPlace.value && {
        settingsButton: buttonPlace.value,
        settingsButtonIcon: settingsIcon(theme.settingsButtonIcon, Boolean(config.tcf)),
      }),
      ...(buttonPlace.value &&
        theme.settingsButtonMargin && { settingsButtonMargin: theme.settingsButtonMargin }),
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

const pickPosition = (position: string) => {
  showBanner()
  theme.position = position
}

const pickPreset = (preset: Preset) => {
  showBanner()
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
    class="grid grid-cols-1 gap-3 xl:grid-cols-[minmax(0,23rem)_minmax(0,1fr)] xl:items-start"
    @submit.prevent="submit"
  >
    <div class="grid min-w-0 grid-cols-1 content-start gap-3 max-xl:order-last">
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
                  v-for="(swatch, side) in SWATCHES[preset]"
                  :key="side"
                  class="h-3 flex-1 rounded-[3px]"
                  :class="swatch"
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
              @click="pickPosition(position)"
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
                :placeholder="t('projects.theme.default')"
                :readonly="!access.canEdit.value"
                @update:model-value="(value) => setToken(name, value)"
              />
            </div>
            <div
              class="ml-[7rem] flex flex-wrap gap-1"
              role="group"
              :aria-label="t(`projects.theme.tokens.${name}`)"
            >
              <button
                v-for="(value, choice) in CHOICES[name]"
                :key="choice"
                type="button"
                class="px-2 py-1 text-xs"
                :class="PICK"
                :aria-pressed="(theme.tokens[name] ?? null) === value"
                :disabled="!access.canEdit.value"
                :data-choice="`${name}-${choice}`"
                @click="setToken(name, value)"
              >
                {{ t(`projects.theme.choices.${choice}`) }}
              </button>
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

      <PrivacyTriggerField
        :trigger="theme.settingsButton"
        :margin="theme.settingsButtonMargin"
        :icon="theme.settingsButtonIcon"
        :disabled="!access.canEdit.value"
        :tcf="Boolean(preview.data.value?.config.tcf)"
        :spacing="theme.tokens.spacing"
        :error="fieldError('settingsButton')"
        :margin-error="
          fieldError('settingsButtonMargin.0') ??
          fieldError('settingsButtonMargin.1') ??
          fieldError('settingsButtonMargin')
        "
        @update:trigger="(value) => ((theme.settingsButton = value), (layer = 'after'))"
        @update:icon="(value) => ((theme.settingsButtonIcon = value), (layer = 'after'))"
        @update:margin="(value) => ((theme.settingsButtonMargin = value), (layer = 'after'))"
      />

      <section
        class="grid grid-cols-[minmax(0,1fr)_auto] items-start gap-x-4 gap-y-1 rounded-panel border border-panel-border bg-panel p-4.5"
        data-language-switcher
      >
        <Label for="theme-language-switcher">{{ t('projects.theme.languageSwitcher') }}</Label>
        <Switch
          id="theme-language-switcher"
          v-model="theme.languageSwitcher"
          class="row-span-2"
          :disabled="!access.canEdit.value"
        />
        <p class="text-sm text-muted">
          {{
            t(
              project.locales.length > 1
                ? 'projects.theme.languageSwitcherHint'
                : 'projects.theme.languageSwitcherOne'
            )
          }}
        </p>
      </section>

      <section
        class="grid grid-cols-[minmax(0,1fr)_auto] items-start gap-x-4 gap-y-1 rounded-panel border border-panel-border bg-panel p-4.5"
        data-service-switches
      >
        <Label for="theme-service-switches">{{ t('projects.theme.serviceSwitches') }}</Label>
        <Switch
          id="theme-service-switches"
          :model-value="theme.serviceSwitches"
          class="row-span-2"
          :disabled="!access.canEdit.value"
          @update:model-value="(value) => ((theme.serviceSwitches = value), (layer = 'settings'))"
        />
        <p class="text-sm text-muted">
          {{
            t(
              preview.data.value?.config.tcf
                ? 'projects.theme.serviceSwitchesTcf'
                : 'projects.theme.serviceSwitchesHint'
            )
          }}
        </p>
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
      >
        <PreviewSheet
          v-model:locale="locale"
          v-model:layer="layer"
          class="xl:hidden"
          :config="previewConfig"
          :texts="previewTexts"
          :error="preview.isError.value"
          :locales="project.locales"
          :way-back="wayBack"
          @guardrails="(problems) => (guardrails = problems)"
          @retry="preview.refetch()"
        />
      </EditorBar>
    </div>

    <PreviewPanel
      v-model:locale="locale"
      v-model:layer="layer"
      class="xl:sticky xl:top-shell-gutter"
      :config="previewConfig"
      :texts="previewTexts"
      :error="preview.isError.value"
      :locales="project.locales"
      :way-back="wayBack"
      @guardrails="(problems) => (guardrails = problems)"
      @retry="preview.refetch()"
    />
  </form>
</template>
