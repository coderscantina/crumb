<script setup lang="ts">
import { Badge } from '~/components/ui/badge'
import { useFormat } from '~/composables/useFormat'
import { useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * The results of a project's latest banner experiment, per variant, over its
 * whole run: first answers, how many accepted or rejected all, opt-in per
 * category, and whether each difference is significant. Renders nothing
 * before an experiment started.
 */
const props = defineProps<{ projectId: string }>()

const { t, te } = useI18n()
const { number, date } = useFormat()

const stats = useReactiveQuery(
  'consentRecords.stats',
  () => ({ projectId: props.projectId, days: 30 }),
  {
    list: true,
  }
)

const experiment = computed(() => stats.data.value?.experiment ?? null)

const rate = (part: number, whole: number): string =>
  whole === 0 ? '–' : `${number(Math.round((part / whole) * 100))}%`

const verdict = (significant: boolean | null) =>
  significant === null
    ? { label: t('experiments.results.notEnough'), variant: 'surface' as const }
    : significant
      ? { label: t('experiments.results.significant'), variant: 'info' as const }
      : { label: t('experiments.results.similar'), variant: 'secondary' as const }

const label = (category: App.Data.CategoryStatData) =>
  te(`projects.categories.${category.key}`)
    ? t(`projects.categories.${category.key}`)
    : (category.name ?? category.key)

const rows = computed(() => {
  const current = experiment.value
  if (!current) return []
  const [a, b] = current.variants
  if (!a || !b) return []
  return [
    {
      key: 'acceptAll',
      label: t('experiments.results.acceptAll'),
      a: rate(a.acceptedAll, a.answers),
      b: rate(b.acceptedAll, b.answers),
      verdict: verdict(current.acceptAll),
    },
    {
      key: 'rejectAll',
      label: t('experiments.results.rejectAll'),
      a: rate(a.rejectedAll, a.answers),
      b: rate(b.rejectedAll, b.answers),
      verdict: null,
    },
    {
      key: 'custom',
      label: t('experiments.results.custom'),
      a: rate(a.custom, a.answers),
      b: rate(b.custom, b.answers),
      verdict: null,
    },
    ...a.categories.map((category, index) => {
      const other = b.categories[index]
      return {
        key: `category-${category.key}`,
        label: label(category),
        a: rate(category.accepted, category.accepted + category.rejected),
        b: other ? rate(other.accepted, other.accepted + other.rejected) : '–',
        verdict: verdict(current.categories[category.key] ?? null),
      }
    }),
  ]
})

const period = computed(() => {
  const current = experiment.value
  if (!current?.startedAt) return ''
  return current.stoppedAt
    ? t('experiments.results.ran', {
        from: date(current.startedAt, { dateStyle: 'medium' }),
        to: date(current.stoppedAt, { dateStyle: 'medium' }),
      })
    : t('experiments.results.since', { date: date(current.startedAt, { dateStyle: 'medium' }) })
})

const answered = computed(
  () => experiment.value?.variants.some((variant) => variant.answers > 0) ?? false
)
</script>

<template>
  <section
    v-if="experiment"
    class="grid content-start gap-4 rounded-panel border border-panel-border bg-panel p-4 sm:p-5"
  >
    <header class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
      <h3 class="text-sm font-medium text-primary select-none">
        {{ t('experiments.results.title') }}
      </h3>
      <p class="text-sm text-muted">
        {{ t(`experiments.status.${experiment.status}`) }} · {{ period }}
      </p>
    </header>

    <p
      v-if="!answered"
      class="text-sm text-muted"
    >
      {{ t('experiments.results.empty') }}
    </p>

    <div v-else>
      <table class="w-full text-sm">
        <thead>
          <tr class="border-b border-border text-left text-muted">
            <th class="py-2 pr-3 font-normal" />
            <th class="py-2 pr-3 text-right font-normal">{{ t('experiments.variants.a') }}</th>
            <th class="py-2 pr-3 text-right font-normal">{{ t('experiments.variants.b') }}</th>
            <th class="hidden py-2 font-normal sm:table-cell">
              {{ t('experiments.results.difference') }}
            </th>
          </tr>
        </thead>
        <tbody class="tabular-nums">
          <tr class="border-b border-border">
            <th
              scope="row"
              class="py-2 pr-3 text-left font-normal text-primary"
            >
              {{ t('experiments.results.answers') }}
            </th>
            <td
              v-for="variant in experiment.variants"
              :key="variant.variant"
              class="py-2 pr-3 text-right font-semibold text-primary"
            >
              {{ number(variant.answers) }}
            </td>
            <td class="hidden sm:table-cell" />
          </tr>
          <tr
            v-for="row in rows"
            :key="row.key"
            class="border-b border-border last:border-b-0"
          >
            <th
              scope="row"
              class="py-2 pr-3 text-left font-normal text-primary"
            >
              <span class="grid justify-items-start gap-1">
                {{ row.label }}
                <Badge
                  v-if="row.verdict"
                  :variant="row.verdict.variant"
                  size="sm"
                  class="sm:hidden"
                >
                  {{ row.verdict.label }}
                </Badge>
              </span>
            </th>
            <td class="py-2 pr-3 text-right align-top text-primary sm:align-middle">{{ row.a }}</td>
            <td class="py-2 pr-3 text-right align-top text-primary sm:align-middle">{{ row.b }}</td>
            <td class="hidden py-2 sm:table-cell">
              <Badge
                v-if="row.verdict"
                :variant="row.verdict.variant"
                size="sm"
              >
                {{ row.verdict.label }}
              </Badge>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <p
      v-if="
        answered &&
        (experiment.acceptAll === null || Object.values(experiment.categories).includes(null))
      "
      class="text-xs text-muted"
    >
      {{ t('experiments.results.notEnoughHint', { minimum: number(experiment.minimum) }) }}
    </p>
    <p class="text-xs text-muted">{{ t('experiments.results.caveat') }}</p>
  </section>
</template>
