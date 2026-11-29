<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import { Checkbox } from '~/components/ui/checkbox'
import { Skeleton } from '~/components/ui/skeleton'
import { Switch } from '~/components/ui/switch'
import { useI18n } from '~/plugins/i18n'

/**
 * A long list of IDs to pick from, as the TCF tab has two: the vendors of
 * the Global Vendor List and Google's ad tech providers. Search by name or
 * ID, a switch for the picked ones, and at most `SHOWN` rows drawn at once.
 * Items come in the order given, so suggestions can lead. With `featured`,
 * an empty search shows only those and the picked ones, and the search
 * reaches the rest.
 */
export interface PickItem {
  id: number
  name: string
  /** A quiet second line, for example why the item is suggested. */
  note?: string
  /** A page about the item, linked beside it. */
  href?: string
}

const props = defineProps<{
  items: readonly PickItem[]
  loading?: boolean
  disabled?: boolean
  searchLabel: string
  /** The link text for `href`. */
  linkLabel?: string
  /** The IDs an empty search shows besides the picked ones. */
  featured?: ReadonlySet<number>
}>()
const picked = defineModel<number[]>({ required: true })

const { t } = useI18n()

/** How many rows the list draws at once; the search narrows the rest. */
const SHOWN = 60

const search = ref('')
const pickedOnly = ref(false)
const set = computed(() => new Set(picked.value))

/** An empty search on a featured list: only the featured and picked items. */
const short = computed(() => props.featured !== undefined && search.value.trim() === '')

const matches = computed(() => {
  const term = search.value.trim().toLowerCase()
  const found = props.items.filter(
    (item) =>
      (!pickedOnly.value || set.value.has(item.id)) &&
      (!short.value || set.value.has(item.id) || props.featured?.has(item.id)) &&
      (term === '' || item.name.toLowerCase().includes(term) || String(item.id) === term)
  )
  return { shown: found.slice(0, SHOWN), total: found.length }
})

const toggle = (id: number, on: boolean) => {
  const next = new Set(picked.value)
  if (on) next.add(id)
  else next.delete(id)
  picked.value = [...next].sort((a, b) => a - b)
}
</script>

<template>
  <div class="grid gap-3">
    <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
      <div
        class="flex h-9 min-w-40 flex-1 items-center gap-2 rounded-control bg-input px-3 focus-within:shadow-[inset_0_0_0_1px_var(--color-ring)]"
      >
        <Icon
          name="lucide:search"
          class="shrink-0 text-muted"
          aria-hidden="true"
        />
        <input
          v-model="search"
          type="search"
          class="h-full min-w-0 flex-1 bg-transparent text-primary outline-none placeholder:text-muted [&::-webkit-search-cancel-button]:hidden"
          :aria-label="searchLabel"
          :placeholder="searchLabel"
        />
      </div>
      <label class="flex items-center gap-2 text-sm text-primary select-none">
        <Switch v-model="pickedOnly" />
        {{ t('projects.tcf.selectedOnly') }}
      </label>
    </div>
    <div
      v-if="loading"
      class="grid gap-1.5"
      aria-busy="true"
    >
      <Skeleton
        v-for="row in 6"
        :key="row"
        class="h-9"
      />
    </div>
    <ul
      v-else
      class="-mx-2 grid max-h-[min(26rem,50dvh)] content-start overflow-y-auto"
    >
      <li
        v-for="item in matches.shown"
        :key="item.id"
        class="flex items-center gap-1"
        :data-pick="item.id"
      >
        <label
          class="flex min-h-9 min-w-0 flex-1 cursor-pointer items-center gap-3 rounded-control px-2 py-1.5 transition-colors duration-100 hover:bg-fill has-focus-visible:bg-fill"
        >
          <Checkbox
            :model-value="set.has(item.id)"
            :disabled="disabled"
            @update:model-value="(on) => toggle(item.id, on === true)"
          />
          <span class="grid min-w-0 flex-1">
            <span class="truncate text-primary">{{ item.name }}</span>
            <span
              v-if="item.note"
              class="truncate text-sm text-muted"
              >{{ item.note }}</span
            >
          </span>
          <span class="text-sm text-muted tabular-nums">{{ item.id }}</span>
        </label>
        <a
          v-if="item.href"
          :href="item.href"
          target="_blank"
          rel="noopener noreferrer"
          class="flex size-9 shrink-0 items-center justify-center rounded-control text-muted hover:bg-fill hover:text-primary"
          :aria-label="`${linkLabel}: ${item.name}`"
          :title="linkLabel"
        >
          <Icon
            name="lucide:external-link"
            aria-hidden="true"
          />
        </a>
      </li>
      <li
        v-if="matches.total === 0"
        class="px-2 py-8 text-center text-pretty text-muted"
      >
        {{
          pickedOnly && search.trim() === ''
            ? t('projects.tcf.nonePicked')
            : short
              ? t('projects.tcf.featuredNone', { total: items.length })
              : t('projects.tcf.noMatches')
        }}
      </li>
      <li
        v-if="matches.total > matches.shown.length"
        class="px-2 py-2 text-sm text-muted"
      >
        {{ t('projects.tcf.more', { shown: matches.shown.length, total: matches.total }) }}
      </li>
      <li
        v-else-if="short && !pickedOnly && matches.total > 0 && items.length > matches.total"
        class="px-2 py-2 text-sm text-pretty text-muted"
        data-pick-rest
      >
        {{ t('projects.tcf.featuredMore', { count: items.length - matches.total }) }}
      </li>
    </ul>
  </div>
</template>
