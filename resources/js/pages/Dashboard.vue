<script setup lang="ts">
import { useClipboard } from '@vueuse/core'

import PageActions from '~/components/app/PageActions.vue'
import Icon from '~/components/Icon.vue'
import { Button } from '~/components/ui/button'
import { PulseDot } from '~/components/ui/pulse-dot'
import { useAuth } from '~/composables/useAuth'
import { useCommandPalette } from '~/composables/useCommandPalette'
import { usePageMeta } from '~/composables/usePageMeta'
import { reactive } from '~/lib/reactive'
import { IS_MAC } from '~/lib/shortcuts'
import { useI18n } from '~/plugins/i18n'

const { t } = useI18n()
const auth = useAuth()
const palette = useCommandPalette()
const connection = reactive.connection.state
const { copy, copied } = useClipboard({ copiedDuring: 1500 })

usePageMeta(() => ({ title: t('nav.dashboard') }))

const connected = computed(() => connection.value === 'connected')

const FEATURE_COMMAND = 'php artisan make:feature Post'
</script>

<template>
  <div class="@container grid gap-6">
    <PageActions>
      <p class="flex items-center gap-2 text-sm text-muted">
        <PulseDot
          size="xs"
          :variant="connected ? 'success' : 'default'"
          :live="connected"
        />
        {{ t('dashboard.connection', { state: connection }) }}
      </p>
    </PageActions>

    <h2 class="max-w-3xl text-3xl font-semibold tracking-tight text-balance text-primary">
      {{ t('dashboard.title', { name: auth.user.value?.name ?? '' }) }}
      <span class="font-normal text-muted">{{ t('dashboard.subtitle') }}</span>
    </h2>

    <!-- The lead step is the banner; the two after it are cards under it. -->
    <section
      class="border-accent-fade flex min-h-15 flex-wrap items-center gap-x-3.5 gap-y-2 rounded-panel border border-transparent py-2.5 pr-2.5 pl-4.5"
    >
      <Icon
        name="lucide:sparkles"
        size="20"
        class="shrink-0 text-accent"
        aria-hidden="true"
      />
      <h3 class="text-base font-semibold text-primary">
        {{ t('dashboard.steps.feature.title') }}
      </h3>
      <p
        class="min-w-0 flex-1 truncate text-base text-muted @max-2xl:basis-full @max-2xl:whitespace-normal"
      >
        {{ t('dashboard.steps.feature.body') }}
      </p>
      <Button
        class="ml-auto"
        @click="copy(FEATURE_COMMAND)"
      >
        <Icon :name="copied ? 'lucide:check' : 'lucide:copy'" />
        {{ copied ? t('dashboard.steps.feature.copied') : t('dashboard.steps.feature.action') }}
      </Button>
    </section>

    <div class="grid gap-3 @2xl:grid-cols-2">
      <section
        class="grid content-start gap-1 rounded-panel border border-panel-border bg-panel p-4.5"
      >
        <h3 class="text-base font-semibold text-primary">
          {{ t('dashboard.steps.docs.title') }}
        </h3>
        <p class="text-sm text-muted">{{ t('dashboard.steps.docs.body') }}</p>
      </section>

      <section
        class="grid content-start gap-1 rounded-panel border border-panel-border bg-panel p-4.5"
      >
        <h3 class="text-base font-semibold text-primary">
          {{ t('dashboard.steps.palette.title') }}
        </h3>
        <p class="text-sm text-muted">{{ t('dashboard.steps.palette.body') }}</p>
        <div class="mt-3 flex gap-1.5">
          <Button
            size="sm"
            @click="palette.open()"
          >
            {{ t('commandPalette.open') }}
            <kbd class="font-sans text-xs text-muted">{{ IS_MAC ? '⌘' : 'Ctrl ' }}K</kbd>
          </Button>
        </div>
      </section>
    </div>
  </div>
</template>
