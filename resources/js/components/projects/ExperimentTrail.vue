<script setup lang="ts">
import { useFormat } from '~/composables/useFormat'
import { useI18n } from '~/plugins/i18n'

/** Who started, stopped or applied an experiment, and when, oldest first. */
defineProps<{ trail: App.Data.ExperimentStepData[] }>()

const { t } = useI18n()
const { date } = useFormat()
</script>

<template>
  <ul
    v-if="trail.length > 0"
    class="grid gap-0.5 text-sm text-muted"
    data-experiment-trail
  >
    <li
      v-for="step in trail"
      :key="`${step.step}-${step.at}`"
    >
      {{
        t(`experiments.trail.${step.step}`, {
          name: step.actorName ?? t('records.history.system'),
          date: date(step.at, { dateStyle: 'medium' }),
        })
      }}
    </li>
  </ul>
</template>
