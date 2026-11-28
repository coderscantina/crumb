<script setup lang="ts">
import { Tabs, TabsList, TabsTrigger } from '~/components/ui/tabs'
import { useStatsPeriod } from '~/composables/useConsentStats'
import { isStatsPeriod, STATS_PERIODS } from '~/lib/consent-stats'
import { useI18n } from '~/plugins/i18n'

/**
 * The period every statistic on the page is shown for. The choice is shared
 * with every other page that has statistics.
 */
const { t } = useI18n()
const days = useStatsPeriod()

const period = computed({
  get: () => String(days.value),
  set: (value: string) => {
    const chosen = Number(value)
    if (isStatsPeriod(chosen)) days.value = chosen
  },
})
</script>

<template>
  <Tabs v-model="period">
    <TabsList :aria-label="t('stats.period.label')">
      <TabsTrigger
        v-for="option in STATS_PERIODS"
        :key="option"
        :value="String(option)"
      >
        {{ t(`stats.period.${option}`) }}
      </TabsTrigger>
    </TabsList>
  </Tabs>
</template>
