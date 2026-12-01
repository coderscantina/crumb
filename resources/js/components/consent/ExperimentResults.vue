<script setup lang="ts">
import ExperimentTrail from '~/components/projects/ExperimentTrail.vue'
import { Badge } from '~/components/ui/badge'
import { SelectField } from '~/components/ui/form'
import { useFormat } from '~/composables/useFormat'
import { useStatSheet } from '~/composables/useStatSheet'
import { useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * The results of a project's banner experiment, per variant, over its whole
 * run: first answers, how many accepted or rejected all, opt-in per
 * category, and whether each difference is significant. The latest one
 * shows first; earlier ones are picked from a list. Renders nothing before
 * an experiment started.
 */
const props = defineProps<{ projectId: string }>()

const { t, te } = useI18n()
const sheet = useStatSheet()
const { number, date } = useFormat()

/** Null follows the latest experiment, so a new one shows once it starts. */
const picked = ref<string | null>(null)
watch(
  () => props.projectId,
  () => {
    picked.value = null
  }
)

const state = useReactiveQuery('experiments.results', () => ({
  projectId: props.projectId,
  experimentId: picked.value,
}))

const experiment = computed(() => state.data.value?.results ?? null)
const runs = computed(() => state.data.value?.experiments ?? [])
const run = computed(() => runs.value.find((candidate) => candidate.id === experiment.value?.id))

const runLabel = (candidate: App.Data.ExperimentRunData): string => {
  const from = date(candidate.startedAt, { dateStyle: 'medium' })
  const period = candidate.stoppedAt
    ? t('experiments.results.ran', { from, to: date(candidate.stoppedAt, { dateStyle: 'medium' }) })
    : t('experiments.results.since', { date: from })
  return `${period} · ${t(`experiments.status.${candidate.status}`)}`
}
const runOptions = computed(() =>
  runs.value.map((candidate) => ({ value: candidate.id, label: runLabel(candidate) }))
)
const selected = computed({
  get: () => experiment.value?.id ?? '',
  set: (id: string) => {
    picked.value = id === runs.value[0]?.id ? null : id
  },
})

const rate = (part: number, whole: number): string =>
  whole === 0 ? '–' : `${number(Math.round((part / whole) * 100))}%`

const verdict = (significant: boolean | null) =>
  significant === null
    ? { label: t('experiments.results.notEnough'), variant: 'surface' as const }
    : significant
      ? { label: t('experiments.results.significant'), variant: 'info' as const }
      : { label: t('experiments.results.similar'), variant: 'secondary' as const }

const label = (category: App.Data.ExperimentCategoryData) =>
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
    ...current.categories.map((category) => ({
      key: `category-${category.key}`,
      label: label(category),
      a: rate(a.accepted[category.key] ?? 0, a.answered[category.key] ?? 0),
      b: rate(b.accepted[category.key] ?? 0, b.answered[category.key] ?? 0),
      verdict: verdict(category.significant),
    })),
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
    class="grid content-start gap-4"
    :class="
      sheet
        ? 'border-t border-border pt-3'
        : 'rounded-panel border border-panel-border bg-panel p-4 sm:p-5'
    "
  >
    <header class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
      <h3 class="text-sm font-medium text-primary select-none">
        {{ t('experiments.results.title') }}
      </h3>
      <p
        v-if="runs.length < 2"
        class="text-sm text-muted"
      >
        {{ t(`experiments.status.${experiment.status}`) }} · {{ period }}
      </p>
    </header>

    <SelectField
      v-if="runs.length > 1"
      id="experiment-results-pick"
      v-model="selected"
      name="experimentId"
      class="max-w-sm"
      :label="t('experiments.results.pick')"
      :options="runOptions"
    />

    <ExperimentTrail
      v-if="run"
      :trail="run.trail"
    />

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
        (experiment.acceptAll === null ||
          experiment.categories.some((category) => category.significant === null))
      "
      class="text-xs text-muted"
    >
      {{ t('experiments.results.notEnoughHint', { minimum: number(experiment.minimum) }) }}
    </p>
    <p class="text-xs text-muted">{{ t('experiments.results.caveat') }}</p>
  </section>
</template>
