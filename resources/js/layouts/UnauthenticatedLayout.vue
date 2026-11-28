<script setup lang="ts">
import ErrorBoundary from '~/components/ErrorBoundary.vue'
import Icon from '~/components/Icon.vue'
import { Button } from '~/components/ui/button'
import { useColorMode } from '~/composables/useColorMode'
import { appConfig } from '~/lib/app-config'
import { useI18n } from '~/plugins/i18n'

const { t } = useI18n()
const route = useRoute()
const { isDark, setMode } = useColorMode()

const brand = appConfig.brand

/** What crumb is, in three lines. The copy lives under `auth.marketing` in the message files. */
const points = ['auth.marketing.pointOne', 'auth.marketing.pointTwo', 'auth.marketing.pointThree']
</script>

<template>
  <div class="grid min-h-svh lg:grid-cols-2">
    <!-- The brand half is decoration, so it is the half that goes first on a
         small screen; nobody signs in by reading the tagline. -->
    <aside
      class="relative hidden flex-col justify-between gap-10 overflow-hidden bg-sidebar p-10 select-none lg:flex"
      aria-hidden="true"
    >
      <div class="flex items-center gap-2.5 text-lg font-semibold text-primary">
        <component
          :is="brand.logo"
          v-if="brand.logo"
          class="size-7"
        />
        <Icon
          v-else
          :name="brand.icon"
          size="24"
          class="text-accent"
        />
        {{ brand.name }}
      </div>

      <div class="max-w-md">
        <p class="text-3xl font-semibold text-balance text-primary">
          {{ t('auth.marketing.headline') }}
        </p>
        <ul class="mt-8 grid gap-3">
          <li
            v-for="point in points"
            :key="point"
            class="flex items-start gap-3 text-base text-foreground"
          >
            <Icon
              name="lucide:check"
              size="16"
              class="mt-1 shrink-0 text-muted"
            />
            {{ t(point) }}
          </li>
        </ul>
      </div>

      <!-- What crumb puts on a site: the default banner, both choices the same size. -->
      <div class="max-w-md rounded-panel border border-border bg-card p-5">
        <p class="text-base font-semibold text-primary">{{ t('auth.marketing.banner.title') }}</p>
        <p class="mt-1 text-sm text-pretty text-muted">{{ t('auth.marketing.banner.text') }}</p>
        <div class="mt-4 grid grid-cols-2 gap-2">
          <span
            v-for="choice in ['reject', 'accept']"
            :key="choice"
            class="flex h-9 items-center justify-center rounded-control bg-primary text-sm font-medium text-primary-foreground"
          >
            {{ t(`auth.marketing.banner.${choice}`) }}
          </span>
        </div>
      </div>
    </aside>

    <main class="flex flex-col overflow-x-clip bg-surface">
      <div class="flex justify-end p-3">
        <!-- Before sign-in is exactly when someone with light sensitivity
             needs the switch, so it is not hidden behind the account menu. -->
        <Button
          variant="ghost"
          size="icon"
          :aria-label="t('colorMode.label')"
          @click="setMode(isDark ? 'light' : 'dark')"
        >
          <Icon :name="isDark ? 'lucide:sun' : 'lucide:moon'" />
        </Button>
      </div>

      <div class="flex flex-1 items-center justify-center px-4 pb-16 sm:px-6">
        <div
          class="w-full"
          :class="route.meta.wide ? 'max-w-2xl' : 'max-w-sm'"
        >
          <ErrorBoundary>
            <slot />
          </ErrorBoundary>
        </div>
      </div>
    </main>
  </div>
</template>
