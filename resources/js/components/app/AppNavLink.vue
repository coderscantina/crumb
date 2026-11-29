<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '~/components/ui/tooltip'
import { isNavigationItemActive } from '~/composables/useNavigation'
import { useRoutePreload } from '~/composables/useRoutePreload'
import { navigationIcon, type NavigationItem } from '~/lib/access-control'
import { useI18n } from '~/plugins/i18n'

const props = defineProps<{
  item: NavigationItem
  /** Rail mode: icon only, label moved into a tooltip. */
  compact?: boolean
}>()

const emit = defineEmits<{ navigate: [] }>()

const { t } = useI18n()
const route = useRoute()
const { preloadRoute, cancelPreload } = useRoutePreload()

const to = computed(() => ({ name: props.item.routeName, params: props.item.params }))
// Decided here, not by RouterLink's own classes: a project's overview is the
// index of its sections, which RouterLink would mark on every one of them.
const active = computed(() => isNavigationItemActive(props.item, route.name))
const label = computed(() => t(props.item.labelKey))
</script>

<template>
  <!-- as-child, so the trigger stays the <a>: a tooltip must not wrap a link
       in a button, which is what kills both the semantics and middle-click. -->
  <TooltipProvider :delay-duration="300">
    <Tooltip>
      <TooltipTrigger as-child>
        <RouterLink
          :to="to"
          class="group/nav flex h-shell-row w-full items-center gap-3 rounded-control px-3 text-sm font-medium text-sidebar-muted transition-colors duration-200 ease-butter hover:bg-sidebar-accent"
          :class="[
            compact && 'justify-center px-0',
            active && 'bg-nav-active text-nav-active-foreground',
          ]"
          :aria-current="active ? 'page' : undefined"
          @mouseenter="preloadRoute(to)"
          @focusin="preloadRoute(to)"
          @mouseleave="cancelPreload(to)"
          @focusout="cancelPreload(to)"
          @click="emit('navigate')"
        >
          <Icon
            :name="navigationIcon(item.icon)"
            size="16"
            class="shrink-0 opacity-80 group-hover/nav:opacity-100"
            aria-hidden="true"
          />
          <span
            class="truncate"
            :class="compact && 'sr-only'"
          >
            {{ label }}
          </span>
        </RouterLink>
      </TooltipTrigger>
      <TooltipContent
        v-if="compact"
        side="right"
      >
        {{ label }}
      </TooltipContent>
    </Tooltip>
  </TooltipProvider>
</template>
