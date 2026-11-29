<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import { SimpleTooltip } from '~/components/ui/tooltip'
import { useFormat } from '~/composables/useFormat'
import { useI18n } from '~/plugins/i18n'

/**
 * How current the statistics are, tucked into a tooltip: they are counted
 * every few minutes, so the last choices may not be in yet. Left out on a
 * phone, where the title row has no room and a tooltip no hover.
 */
const props = defineProps<{ stats: App.Data.ConsentStatsData | undefined }>()

const { t } = useI18n()
const { dateTime } = useFormat()

const text = computed(() =>
  props.stats?.countedUntil
    ? t('stats.countedUntil', { time: dateTime(props.stats.countedUntil) })
    : t('stats.notCounted')
)
</script>

<template>
  <SimpleTooltip
    v-if="stats"
    :tooltip="text"
    as-child
  >
    <button
      type="button"
      class="inline-flex size-8 items-center max-sm:hidden justify-center rounded-control text-muted hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
      :aria-label="text"
    >
      <Icon
        name="lucide:clock"
        size="16"
        aria-hidden="true"
      />
    </button>
  </SimpleTooltip>
</template>
