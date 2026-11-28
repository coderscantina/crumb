<script setup lang="ts">
import { Skeleton } from '~/components/ui/skeleton'
import { Tabs, TabsList, TabsTrigger } from '~/components/ui/tabs'
import { useFormat } from '~/composables/useFormat'
import { useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/** How often visitors accepted each category of a project, over a chosen number of days. */
const props = defineProps<{ projectId: string }>()

const { t, te } = useI18n()
const { number, date } = useFormat()

const PERIODS = [7, 30, 90, 365] as const
type Period = (typeof PERIODS)[number]
const days = ref<Period>(30)
const period = computed({
  get: () => String(days.value),
  set: (value: string) => {
    days.value = PERIODS.find((candidate) => String(candidate) === value) ?? 30
  },
})

const stats = useReactiveQuery(
  'consentRecords.stats',
  () => ({ projectId: props.projectId, days: days.value }),
  { list: true }
)

const label = (category: App.Data.CategoryStatData) =>
  te(`projects.categories.${category.key}`)
    ? t(`projects.categories.${category.key}`)
    : (category.name ?? category.key)

const rows = computed(() =>
  (stats.data.value?.categories ?? []).map((category) => {
    const answered = category.accepted + category.rejected
    return {
      category,
      answered,
      rate: answered === 0 ? null : Math.round((category.accepted / answered) * 100),
    }
  })
)
</script>

<template>
  <section
    class="grid content-start gap-4 rounded-panel border border-panel-border bg-panel p-4 sm:p-5"
  >
    <header class="flex flex-wrap items-center justify-between gap-3">
      <h3 class="text-sm font-medium text-primary select-none">{{ t('consent.stats.title') }}</h3>
      <Tabs
        v-model="period"
        class="w-full overflow-x-auto [contain:inline-size] sm:w-auto sm:[contain:none]"
      >
        <TabsList>
          <TabsTrigger
            v-for="option in PERIODS"
            :key="option"
            :value="String(option)"
          >
            {{ t('consent.stats.days', { days: option }) }}
          </TabsTrigger>
        </TabsList>
      </Tabs>
    </header>

    <div class="grid gap-0.5">
      <Skeleton
        v-if="!stats.data.value"
        class="h-8 w-24"
      />
      <p
        v-else
        class="text-2xl font-semibold text-primary tabular-nums"
      >
        {{ number(stats.data.value.total) }}
      </p>
      <p class="text-sm text-muted select-none">
        {{
          stats.data.value
            ? t('consent.stats.total', {
                since: date(stats.data.value.since, { dateStyle: 'medium' }),
              })
            : t('consent.stats.totalLoading')
        }}
      </p>
    </div>

    <ul class="grid gap-4">
      <li
        v-for="{ category, answered, rate } in rows"
        :key="category.key"
        class="grid gap-1.5"
      >
        <div class="flex items-baseline justify-between gap-3">
          <span class="text-sm text-primary">{{ label(category) }}</span>
          <span class="text-sm font-semibold text-primary tabular-nums">
            {{ rate === null ? '–' : t('consent.stats.rate', { rate }) }}
          </span>
        </div>
        <div
          class="h-1.5 overflow-hidden rounded-full bg-fill"
          role="presentation"
        >
          <div
            class="h-full rounded-full bg-accent motion-safe:transition-[width] motion-safe:duration-300"
            :style="{ width: `${rate ?? 0}%` }"
          />
        </div>
        <p class="text-xs text-muted tabular-nums">
          {{
            answered === 0
              ? t('consent.stats.none')
              : t('consent.stats.counts', {
                  accepted: number(category.accepted),
                  rejected: number(category.rejected),
                })
          }}
        </p>
      </li>
    </ul>
  </section>
</template>
