<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import {
  Command,
  CommandEmpty,
  CommandGroup,
  CommandInput,
  CommandItem,
  CommandList,
  CommandSeparator,
} from '~/components/ui/command'
import { Popover, PopoverContent, PopoverTrigger } from '~/components/ui/popover'
import { Spinner } from '~/components/ui/spinner'
import { useI18n } from '~/plugins/i18n'

export interface ScopeOption {
  /** `null` is the "every one of them" entry, such as all clients. */
  id: string | null
  label: string
  hint?: string
}

/**
 * One step of the top bar's scope: the current team, client or project as a
 * button that opens a searchable list of its siblings. Without `options` it
 * is a plain label, for a scope the user cannot change.
 */
const props = defineProps<{
  /** What the step is, e.g. "Client". Names the trigger and the list. */
  kind: string
  label: string
  /** Show `label` as a prompt rather than a chosen value. */
  empty?: boolean
  options?: ScopeOption[]
  selected?: string | null
  loading?: boolean
  searchPlaceholder?: string
}>()

const emit = defineEmits<{ select: [id: string | null] }>()
const open = defineModel<boolean>('open', { default: false })

const { t } = useI18n()

const pick = (id: string | null) => {
  open.value = false
  if (id !== (props.selected ?? null)) emit('select', id)
}
</script>

<template>
  <span
    v-if="!options"
    class="flex h-shell-control min-w-0 items-center gap-2 px-2 text-sm font-medium text-primary"
  >
    <slot name="leading" />
    <span class="truncate">{{ label }}</span>
    <slot name="trailing" />
  </span>

  <Popover
    v-else
    v-model:open="open"
  >
    <PopoverTrigger
      class="flex h-shell-control max-w-64 min-w-0 cursor-pointer items-center gap-2 rounded-control px-2 text-sm font-medium transition-colors duration-200 ease-butter hover:bg-fill data-[state=open]:bg-fill"
      :class="empty ? 'text-muted' : 'text-primary'"
      :aria-label="`${kind}: ${label}`"
    >
      <slot name="leading" />
      <span class="truncate">{{ label }}</span>
      <slot name="trailing" />
      <Icon
        name="lucide:chevrons-up-down"
        size="14"
        class="shrink-0 text-muted"
        aria-hidden="true"
      />
    </PopoverTrigger>

    <PopoverContent
      align="start"
      class="w-72 p-0"
    >
      <Command :model-value="selected ?? ''">
        <CommandInput :placeholder="searchPlaceholder ?? t('scope.search')" />
        <CommandList>
          <div
            v-if="loading"
            class="flex justify-center py-6"
          >
            <Spinner />
          </div>
          <template v-else>
            <CommandEmpty>{{ t('commandPalette.empty') }}</CommandEmpty>
            <CommandGroup :heading="kind">
              <CommandItem
                v-for="option in options"
                :key="option.id ?? ''"
                :value="option.id ?? ''"
                @select="pick(option.id)"
              >
                <span class="grid min-w-0 flex-1">
                  <span class="truncate">{{ option.label }}</span>
                  <span
                    v-if="option.hint"
                    class="truncate text-xs opacity-70"
                  >
                    {{ option.hint }}
                  </span>
                </span>
                <Icon
                  v-if="option.id === (selected ?? null)"
                  name="lucide:check"
                  class="ml-auto"
                />
              </CommandItem>
            </CommandGroup>
          </template>
          <template v-if="$slots.footer">
            <CommandSeparator />
            <div
              class="grid p-1"
              @click="open = false"
            >
              <slot name="footer" />
            </div>
          </template>
        </CommandList>
      </Command>
    </PopoverContent>
  </Popover>
</template>
