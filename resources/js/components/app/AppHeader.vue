<script setup lang="ts">
import AppBrand from '~/components/app/AppBrand.vue'
import AppBreadcrumbs from '~/components/app/AppBreadcrumbs.vue'
import AppScopeSelector from '~/components/app/AppScopeSelector.vue'
import AppUserMenu from '~/components/app/AppUserMenu.vue'
import Icon from '~/components/Icon.vue'
import NotificationBell from '~/components/notifications/NotificationBell.vue'
import { Button } from '~/components/ui/button'
import { useCommandPalette } from '~/composables/useCommandPalette'
import { appConfig } from '~/lib/app-config'
import { useI18n } from '~/plugins/i18n'

/**
 * The top bar: a row of the frame above the canvas, with no edge of its own.
 * It carries the scope selector (team, client, project), the way back up from
 * a page below another page, the bell and the account menu. The palette
 * trigger lives in the sidebar; a phone has no sidebar, so it gets an icon here.
 */
const { t } = useI18n()
const palette = useCommandPalette()

const features = appConfig.features
</script>

<template>
  <!-- `pt-safe` keeps it under a notch when the app runs from the home screen. -->
  <header
    class="@container sticky top-0 z-20 shrink-0 bg-sidebar pt-safe [--fill:var(--sidebar-accent)] [--secondary:var(--sidebar-accent)] lg:static lg:pr-shell-inset lg:pl-0"
  >
    <div class="flex h-shell-header min-w-0 items-center gap-2 px-3 lg:px-0">
      <!-- The phone has no sidebar to hold the brand, so the header does. The
           menu itself lives in the tab bar, within reach of a thumb. -->
      <AppBrand
        compact
        class="lg:hidden"
      />

      <AppScopeSelector />

      <AppBreadcrumbs
        v-if="features.breadcrumbs"
        class="hidden min-w-0 shrink-[3] @3xl:block"
      />

      <div class="ml-auto flex shrink-0 items-center gap-1.5">
        <Button
          v-if="features.commandPalette"
          variant="ghost"
          size="icon"
          class="text-muted lg:hidden"
          :aria-label="t('commandPalette.open')"
          @click="palette.open()"
        >
          <Icon name="lucide:search" />
        </Button>

        <NotificationBell />

        <AppUserMenu />
      </div>
    </div>
  </header>
</template>
