<script setup lang="ts">
import { ListboxFilter } from 'reka-ui'

import Icon from '~/components/Icon.vue'
import { Button } from '~/components/ui/button'
import { Command, CommandList } from '~/components/ui/command'
import { Popover, PopoverContent, PopoverTrigger } from '~/components/ui/popover'
import { Skeleton } from '~/components/ui/skeleton'
import { useI18n } from '~/plugins/i18n'

/**
 * One step of the top bar's scope (team, client or project): the chosen one
 * as a button that opens a searchable list, or a plain label when there is
 * nothing to choose from. The default slot fills the list and filters it by
 * `term`; type to filter, arrows to move, Enter to go, Escape to close.
 */
const props = defineProps<{
  /** What the step is, such as "Client". Names the trigger. */
  kind: string
  /** The chosen one's name, or null for the prompt. */
  value: string | null
  prompt: string
  placeholder: string
  /** False shows the step as a label with no list. */
  interactive?: boolean
  /** The chosen one is known but its name has not arrived. */
  resolving?: boolean
  loading?: boolean
  failed?: boolean
}>()

defineEmits<{ retry: [] }>()

const open = defineModel<boolean>('open', { default: false })
const term = defineModel<string>('term', { default: '' })

watch(open, (value) => {
  if (!value) term.value = ''
})

const { t } = useI18n()

const label = computed(() => props.value ?? props.prompt)
</script>

<template>
  <span
    v-if="!interactive"
    class="flex h-shell-control min-w-0 items-center gap-2 px-1.5 text-sm font-medium"
    :class="value === null ? 'text-muted' : 'text-primary'"
  >
    <slot name="leading" />
    <span class="truncate">{{ label }}</span>
  </span>

  <Popover
    v-else
    v-model:open="open"
  >
    <PopoverTrigger as-child>
      <button
        type="button"
        class="flex h-shell-control max-w-full min-w-0 cursor-pointer items-center gap-2 rounded-control px-1.5 text-sm font-medium transition-colors duration-200 ease-butter select-none hover:bg-fill focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring data-[state=open]:bg-fill"
        :class="value === null && !resolving ? 'text-muted' : 'text-primary'"
        :aria-label="`${kind}: ${label}`"
      >
        <slot name="leading" />
        <Skeleton
          v-if="resolving"
          class="h-4 w-24"
        />
        <span
          v-else
          class="truncate"
        >
          {{ label }}
        </span>
        <Icon
          name="lucide:chevron-down"
          size="14"
          class="shrink-0 text-muted"
          aria-hidden="true"
        />
      </button>
    </PopoverTrigger>

    <PopoverContent
      align="start"
      :side-offset="6"
      class="max-h-none w-[min(24rem,calc(100vw-1.5rem))] overflow-hidden p-0"
    >
      <Command>
        <div class="flex items-center gap-2 border-b border-border px-3">
          <Icon
            name="lucide:search"
            class="shrink-0 text-muted"
            aria-hidden="true"
          />
          <ListboxFilter
            v-model="term"
            auto-focus
            type="search"
            autocomplete="off"
            spellcheck="false"
            class="h-11 w-full bg-transparent text-sm outline-none placeholder:text-muted [&::-webkit-search-cancel-button]:hidden"
            :placeholder="placeholder"
            :aria-label="placeholder"
          />
        </div>

        <CommandList
          class="max-h-[min(26rem,calc(var(--reka-popover-content-available-height,100vh)-4rem))] scroll-pt-1 scroll-pb-24"
        >
          <div
            v-if="loading"
            class="grid gap-1 p-2"
            aria-busy="true"
          >
            <Skeleton
              v-for="n in 4"
              :key="n"
              class="h-8 w-full"
            />
          </div>

          <div
            v-else-if="failed"
            class="grid justify-items-center gap-3 px-4 py-6 text-center"
          >
            <p class="text-sm text-muted">{{ t('scope.failed') }}</p>
            <Button
              size="sm"
              @click="$emit('retry')"
            >
              {{ t('errorBoundary.retry') }}
            </Button>
          </div>

          <slot v-else />
        </CommandList>
      </Command>
    </PopoverContent>
  </Popover>
</template>
