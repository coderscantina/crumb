<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import StatPanel from '~/components/stats/StatPanel.vue'
import { useFormat } from '~/composables/useFormat'
import { useI18n } from '~/plugins/i18n'

/**
 * What TCF on this project rests on, all of it the installation's: the
 * Global Vendor List in use and its age, the CMP ID and whether IAB's CMP
 * list knows it, and a suspension by the operator. A healthy line is a
 * check and its words; amber and red are for what blocks a TCF publish.
 */
const props = defineProps<{ settings: App.Data.TcfSettingData }>()

const { t } = useI18n()
const { date, relative } = useFormat()

/** IAB publishes a new list every week; one this old means `tcf:sync` has stopped. */
const STALE_DAYS = 14

const ICONS = {
  good: ['lucide:check', 'text-success'],
  warn: ['lucide:triangle-alert', 'text-warning'],
  bad: ['lucide:octagon-x', 'text-destructive'],
} as const
type Tone = keyof typeof ICONS

const CMP_TONES = {
  listed: 'good',
  test: 'warn',
  unsynced: 'warn',
  unlisted: 'bad',
  deleted: 'bad',
} as const satisfies Record<App.Data.TcfSettingData['cmpListed'], Tone>

const rows = computed(() => {
  const { gvlVersion, gvlUpdatedAt, cmpId, cmpListed, suspendedAt } = props.settings
  const stale =
    gvlUpdatedAt !== null && Date.now() - new Date(gvlUpdatedAt).getTime() > STALE_DAYS * 86_400_000

  return [
    {
      key: 'gvl',
      label: t('projects.tcf.gvl'),
      tone: (gvlVersion === null || stale ? 'warn' : 'good') as Tone,
      text:
        gvlVersion !== null && gvlUpdatedAt
          ? t('projects.tcf.gvlVersion', { version: gvlVersion, date: date(gvlUpdatedAt) })
          : t('projects.tcf.noGvl'),
      detail:
        gvlUpdatedAt === null
          ? null
          : stale
            ? t('projects.tcf.status.gvlStale', { when: relative(gvlUpdatedAt) })
            : t('projects.tcf.status.gvlAge', { when: relative(gvlUpdatedAt) }),
    },
    {
      key: 'cmp',
      label: t('projects.tcf.cmpId'),
      tone: CMP_TONES[cmpListed] as Tone,
      text: String(cmpId),
      detail: t(`projects.tcf.status.cmp.${cmpListed}`),
    },
    ...(suspendedAt === null
      ? []
      : [
          {
            key: 'suspended',
            label: t('projects.tcf.status.suspendedLabel'),
            tone: 'bad' as Tone,
            text: t('projects.tcf.status.suspended', { date: date(suspendedAt) }),
            detail: t('projects.tcf.status.suspendedHint'),
          },
        ]),
  ]
})
</script>

<template>
  <StatPanel
    :title="t('projects.tcf.status.title')"
    data-tcf-status
  >
    <ul class="grid gap-3">
      <li
        v-for="row in rows"
        :key="row.key"
        class="flex items-start gap-2.5"
        :data-status="row.key"
        :data-tone="row.tone"
      >
        <Icon
          :name="ICONS[row.tone][0]"
          class="mt-1 shrink-0"
          :class="ICONS[row.tone][1]"
          aria-hidden="true"
        />
        <span class="grid min-w-0">
          <span class="text-sm text-muted">{{ row.label }}</span>
          <span class="font-medium text-primary tabular-nums">{{ row.text }}</span>
          <span
            v-if="row.detail"
            class="text-sm text-pretty text-muted"
            >{{ row.detail }}</span
          >
        </span>
      </li>
    </ul>
  </StatPanel>
</template>
