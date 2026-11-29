<script setup lang="ts">
import AppBrand from '~/components/app/AppBrand.vue'
import AppJumpField from '~/components/app/AppJumpField.vue'
import AppNavLink from '~/components/app/AppNavLink.vue'
import AppSidebarNav from '~/components/app/AppSidebarNav.vue'
import AppSidebarResizer from '~/components/app/AppSidebarResizer.vue'
import Icon from '~/components/Icon.vue'
import { Button } from '~/components/ui/button'
import { useAuth } from '~/composables/useAuth'
import { useNavigation } from '~/composables/useNavigation'
import { useSidebar } from '~/composables/useSidebar'
import { settingsNavigationItem } from '~/lib/access-control'
import { appConfig } from '~/lib/app-config'
import { runtimeConfig } from '~/lib/runtime-config'
import { useI18n } from '~/plugins/i18n'

const { t } = useI18n()
const auth = useAuth()
const sidebar = useSidebar()
const { area } = useNavigation()
const dragging = ref(false)
</script>

<template>
  <!-- No edge against the canvas: the canvas is its own panel, so the frame
       needs no line to say where it stops. -->
  <aside
    id="app-sidebar"
    class="relative hidden shrink-0 flex-col bg-sidebar text-sidebar-foreground select-none lg:flex"
    :class="!dragging && 'transition-[width] duration-200 ease-butter'"
    :style="{ width: `${sidebar.currentWidth.value}px` }"
  >
    <div
      class="flex h-shell-header shrink-0 items-center gap-1 pr-2 pl-3"
      :class="sidebar.collapsed.value && 'justify-center px-0'"
    >
      <AppBrand :compact="sidebar.collapsed.value" />
      <Button
        v-if="sidebar.collapsible && !sidebar.collapsed.value"
        variant="ghost"
        size="icon"
        class="ml-auto text-sidebar-muted hover:bg-sidebar-accent hover:text-sidebar-accent-foreground"
        :aria-label="t('shell.toggleSidebar')"
        aria-expanded="true"
        aria-controls="app-sidebar"
        @click="sidebar.toggle()"
      >
        <Icon name="lucide:panel-left-close" />
      </Button>
    </div>

    <div
      v-if="appConfig.features.commandPalette"
      class="shrink-0 px-3 pb-3"
      :class="sidebar.collapsed.value && 'px-2'"
    >
      <AppJumpField :compact="sidebar.collapsed.value" />
    </div>

    <AppSidebarNav :compact="sidebar.collapsed.value" />

    <!-- Pinned under the navigation of the team and of a project. Inside
         settings the back row takes its place. -->
    <div
      v-if="auth.ready.value && area !== 'settings'"
      class="shrink-0 pb-3"
      :class="sidebar.collapsed.value ? 'px-2' : 'px-3'"
    >
      <AppNavLink
        :item="settingsNavigationItem"
        :compact="sidebar.collapsed.value"
      />
    </div>

    <div
      v-if="sidebar.collapsible && sidebar.collapsed.value"
      class="flex shrink-0 justify-center pb-3"
    >
      <Button
        variant="ghost"
        size="icon"
        class="text-sidebar-muted hover:bg-sidebar-accent hover:text-sidebar-accent-foreground"
        :aria-label="t('shell.toggleSidebar')"
        aria-expanded="false"
        aria-controls="app-sidebar"
        @click="sidebar.toggle()"
      >
        <Icon name="lucide:panel-left-open" />
      </Button>
    </div>

    <p
      v-if="runtimeConfig.version && !sidebar.collapsed.value"
      class="shrink-0 truncate px-6 pb-3 text-2xs text-sidebar-muted tabular-nums"
    >
      {{ runtimeConfig.version }}
    </p>

    <AppSidebarResizer
      v-if="sidebar.resizable && !sidebar.collapsed.value"
      v-model:dragging="dragging"
    />
  </aside>
</template>
