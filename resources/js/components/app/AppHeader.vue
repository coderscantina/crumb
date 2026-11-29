<script setup lang="ts">
import AppBrand from '~/components/app/AppBrand.vue'
import AppScopeSwitcher from '~/components/app/AppScopeSwitcher.vue'
import AppUserMenu from '~/components/app/AppUserMenu.vue'
import Icon from '~/components/Icon.vue'
import NotificationBell from '~/components/notifications/NotificationBell.vue'
import { Button } from '~/components/ui/button'
import { useCommandPalette } from '~/composables/useCommandPalette'
import { appConfig } from '~/lib/app-config'
import { useI18n } from '~/plugins/i18n'

/**
 * The top bar: a row of the frame above the canvas, with no edge of its own.
 * It carries the team, client and project scope, the bell and the account menu. The palette
 * trigger lives in the sidebar; a phone has no sidebar, so it gets an icon here.
 */
const { t } = useI18n()
const palette = useCommandPalette()

const features = appConfig.features
</script>

<template>
  <!-- `pt-safe` keeps it under a notch when the app runs from the home screen. -->
  <header
    class="sticky top-0 z-20 shrink-0 bg-sidebar pt-safe [--fill:var(--sidebar-accent)] [--secondary:var(--sidebar-accent)] lg:static lg:pr-shell-inset lg:pl-shell-gutter-x"
  >
    <div class="flex h-shell-header min-w-0 items-center gap-2 px-3 lg:px-0">
      <!-- The phone has no sidebar to hold the brand, so the header does. The
           menu itself lives in the tab bar, within reach of a thumb. -->
      <AppBrand
        compact
        class="lg:hidden"
      />

      <AppScopeSwitcher class="max-sm:hidden" />
      <AppScopeSwitcher
        compact
        class="sm:hidden"
      />

      <div class="ml-auto flex items-center gap-1.5">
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
