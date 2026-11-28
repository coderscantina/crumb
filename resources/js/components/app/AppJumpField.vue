<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '~/components/ui/tooltip'
import { useCommandPalette } from '~/composables/useCommandPalette'
import { IS_MAC } from '~/lib/shortcuts'
import { useI18n } from '~/plugins/i18n'

/**
 * The command palette's trigger, under the brand: a filled field with the
 * shortcut hint. The rail turns it into an icon button with a tooltip.
 */
defineProps<{ compact?: boolean }>()

const emit = defineEmits<{ open: [] }>()

const { t } = useI18n()
const palette = useCommandPalette()

const open = () => {
  palette.open()
  emit('open')
}
</script>

<template>
  <TooltipProvider :delay-duration="300">
    <Tooltip>
      <TooltipTrigger as-child>
        <button
          type="button"
          class="flex h-shell-control w-full cursor-pointer items-center gap-2.5 rounded-control bg-sidebar-accent pr-1.5 pl-3 text-sm text-sidebar-muted transition-colors duration-200 ease-butter hover:text-sidebar-accent-foreground"
          :class="compact && 'justify-center px-0'"
          :aria-label="t('commandPalette.open')"
          aria-keyshortcuts="Meta+K Control+K"
          @click="open"
        >
          <Icon
            name="lucide:search"
            size="16"
            class="shrink-0"
            aria-hidden="true"
          />
          <template v-if="!compact">
            <span class="truncate">{{ t('commandPalette.jump') }}</span>
            <kbd
              class="ml-auto rounded-md bg-fill-strong px-1.5 py-0.5 font-sans text-xs text-sidebar-foreground"
              aria-hidden="true"
            >
              {{ IS_MAC ? '⌘' : 'Ctrl ' }}K
            </kbd>
          </template>
        </button>
      </TooltipTrigger>
      <TooltipContent
        v-if="compact"
        side="right"
      >
        {{ t('commandPalette.jump') }}
      </TooltipContent>
    </Tooltip>
  </TooltipProvider>
</template>
