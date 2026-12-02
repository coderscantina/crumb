<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import BannerPreview from '~/components/projects/BannerPreview.vue'
import { Button } from '~/components/ui/button'
import { SelectField } from '~/components/ui/form'
import { Spinner } from '~/components/ui/spinner'
import { Tabs, TabsList, TabsTrigger } from '~/components/ui/tabs'
import { useColorMode } from '~/composables/useColorMode'
import type { PreviewLayer } from '~/lib/preview-frame'
import { useI18n } from '~/plugins/i18n'

import type { Config, LocaleFile } from '../../../../packages/runtime/src/contract'

/**
 * The banner preview with its controls: which layer, the visitor's colour
 * mode and screen, and the language when `locales` offers more than one.
 * With `wayBack` it also shows the page after the choice, with the button or
 * the site's link back to the settings.
 * Used beside the theme and the texts, and in their phone preview sheet.
 * `config` and `texts` are null while the preview loads; `error` says the
 * preview query failed, and `retry` asks it again.
 */
const props = defineProps<{
  config: Config | null
  texts: LocaleFile | null
  error?: boolean
  /** The languages to pick from. Left out, the panel shows the language of `texts`. */
  locales?: string[]
  /** How visitors get back to the settings. Left out, the panel does not show it. */
  wayBack?: 'button' | 'link' | 'none'
}>()
const locale = defineModel<string>('locale')
const layer = defineModel<PreviewLayer>('layer', { default: 'banner' })
const emit = defineEmits<{ guardrails: [problems: string[]]; retry: [] }>()

const { t } = useI18n()
const { isDark } = useColorMode()

const width = ref<'full' | 'phone'>('full')
const scheme = ref<'light' | 'dark'>(isDark.value ? 'dark' : 'light')
const id = useId()
</script>

<template>
  <div class="grid min-w-0 grid-cols-1 content-start gap-3">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <Tabs v-model="layer">
        <TabsList :aria-label="t('projects.theme.previewLayer')">
          <TabsTrigger value="banner">{{ t('projects.theme.firstLayer') }}</TabsTrigger>
          <TabsTrigger value="settings">{{ t('projects.theme.settingsLayer') }}</TabsTrigger>
          <TabsTrigger
            v-if="wayBack"
            value="after"
            >{{ t('projects.theme.wayBack') }}</TabsTrigger
          >
        </TabsList>
      </Tabs>
      <div class="flex flex-wrap items-center gap-2">
        <div
          v-if="locales && locales.length > 1"
          class="w-40"
        >
          <label
            :for="`${id}-locale`"
            class="sr-only"
            >{{ t('projects.theme.previewLocale') }}</label
          >
          <SelectField
            :id="`${id}-locale`"
            v-model="locale"
            name="preview-locale"
            :options="
              locales.map((code) => ({ value: code, label: t(`projects.locales.${code}`) }))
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
      v-if="props.config && props.texts"
      :config="props.config"
      :texts="props.texts"
      :layer="layer"
      :width="width"
      :scheme="scheme"
      :link="wayBack === 'link' ? t('projects.theme.trigger.linkText') : null"
      @guardrails="(problems) => emit('guardrails', problems)"
    />
    <div
      v-else-if="error"
      class="grid h-[calc(min(34rem,70dvh)+1.625rem)] content-center justify-items-center gap-3 rounded-panel border border-panel-border bg-sidebar px-6 text-center"
      role="alert"
    >
      <p class="text-muted">{{ t('projects.theme.previewError') }}</p>
      <Button
        type="button"
        variant="default"
        size="sm"
        @click="emit('retry')"
      >
        {{ t('errorBoundary.retry') }}
      </Button>
    </div>
    <div
      v-else
      class="grid h-[calc(min(34rem,70dvh)+1.625rem)] place-items-center rounded-panel border border-panel-border bg-sidebar"
      aria-busy="true"
    >
      <p class="flex items-center gap-2 text-sm text-muted">
        <Spinner />
        {{ t('projects.theme.previewDrawing') }}
      </p>
    </div>
    <p
      v-if="layer === 'after' && wayBack"
      class="text-sm text-pretty text-muted"
      data-way-back-note
    >
      {{ t(`projects.theme.wayBackNotes.${wayBack}`) }}
    </p>
  </div>
</template>
