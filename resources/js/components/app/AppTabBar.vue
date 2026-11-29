<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import { useAuth } from '~/composables/useAuth'
import { isNavigationItemActive, useNavigation } from '~/composables/useNavigation'
import { useSidebar } from '~/composables/useSidebar'
import { navigationIcon } from '~/lib/access-control'
import { appConfig } from '~/lib/app-config'
import { useI18n } from '~/plugins/i18n'

/**
 * The phone's navigation: the first few items of the place the user is in
 * (the team, a project, settings) as thumb-reach tabs, and a trailing "Menu"
 * tab that opens the drawer with everything else. Hidden from `lg` up, where
 * the sidebar takes over.
 *
 * A tab shows the item's short label where it has one, so a long name such
 * as "Consent records" is not cut off at 360 px; the full name stays the
 * tab's accessible name.
 *
 * Sits above the home indicator through `pb-safe`, so on a notched phone the
 * tabs are never under the system gesture bar.
 */
const { t } = useI18n()
const auth = useAuth()
const route = useRoute()
const sidebar = useSidebar()
const { items } = useNavigation()

const tabs = computed(() => items.value.slice(0, appConfig.mobile.tabBarItems))
</script>

<template>
  <nav
    v-if="auth.ready.value"
    :aria-label="t('shell.mobileNavigation')"
    class="fixed inset-x-0 bottom-0 z-30 border-t border-sidebar-border bg-sidebar/85 pb-safe backdrop-blur-md lg:hidden"
  >
    <ul class="grid h-shell-tabbar auto-cols-fr grid-flow-col">
      <li
        v-for="item in tabs"
        :key="item.routeName"
      >
        <RouterLink
          :to="{ name: item.routeName, params: item.params }"
          class="group/tab flex h-full min-w-0 flex-col items-center justify-center gap-1 px-1 text-2xs font-medium text-sidebar-muted transition-colors duration-200 ease-butter active:text-sidebar-accent-foreground aria-[current=page]:text-sidebar-accent-foreground"
          :aria-current="isNavigationItemActive(item, route.name) ? 'page' : undefined"
          :aria-label="
            item.shortLabelKey && t(item.shortLabelKey) !== t(item.labelKey)
              ? t(item.labelKey)
              : undefined
          "
          data-tab
        >
          <span
            class="grid h-7 w-12 place-items-center rounded-full transition-colors duration-200 ease-butter group-aria-[current=page]/tab:bg-sidebar-accent"
          >
            <Icon
              :name="navigationIcon(item.icon)"
              size="20"
              aria-hidden="true"
            />
          </span>
          <span class="max-w-full truncate">{{ t(item.shortLabelKey ?? item.labelKey) }}</span>
        </RouterLink>
      </li>
      <li>
        <button
          type="button"
          class="flex h-full w-full flex-col items-center justify-center gap-1 text-2xs font-medium text-sidebar-muted transition-colors duration-200 ease-butter active:text-sidebar-accent-foreground"
          :aria-expanded="sidebar.mobileOpen.value"
          @click="sidebar.mobileOpen.value = true"
        >
          <span class="grid h-7 w-12 place-items-center rounded-full">
            <Icon
              name="lucide:menu"
              size="20"
              aria-hidden="true"
            />
          </span>
          <span>{{ t('shell.menu') }}</span>
        </button>
      </li>
    </ul>
  </nav>
</template>
