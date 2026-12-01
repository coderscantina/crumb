<script setup lang="ts">
import ChangeIndicator from '~/components/stats/ChangeIndicator.vue'
import Sparkline from '~/components/stats/Sparkline.vue'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '~/components/ui/table'
import TableEmptyRow from '~/components/ui/TableEmptyRow.vue'
import TableLoadingRow from '~/components/ui/TableLoadingRow.vue'
import { useStatsFormat, useStatsPeriod } from '~/composables/useConsentStats'
import { optInRate, rejectRate } from '~/lib/consent-stats'
import { projectRoute } from '~/lib/project-routes'
import { useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * The projects with the most choices in the period: how many, the course
 * over the period, the change against the period before, and what visitors
 * did. A row opens that project's statistics. A section of the dashboard's
 * sheet: a hairline, a quiet heading, and the table on the page's edges.
 */
const props = defineProps<{ clientId?: string }>()

const { t } = useI18n()
const format = useStatsFormat()
const days = useStatsPeriod()

const projects = useReactiveQuery(
  'projects.consent',
  () => ({ clientId: props.clientId ?? null, days: days.value, all: false }),
  { list: true }
)

const rows = computed(() =>
  (projects.data.value ?? []).map((project) => ({
    project,
    to: projectRoute(project.projectId, 'consent'),
    optIn: optInRate(project),
    reject: rejectRate(project),
    change:
      project.previousRecords === 0
        ? null
        : {
            value: Math.round(
              ((project.records - project.previousRecords) / project.previousRecords) * 100
            ),
            label: format.wholePercent(
              Math.abs(project.records - project.previousRecords) / project.previousRecords
            ),
            title: t(`stats.before.${days.value}`),
          },
  }))
)

const share = (rate: number | null) => (rate === null ? '–' : format.percent(rate))
const columns = computed(() => (props.clientId ? 6 : 7))
</script>

<template>
  <section class="grid border-t border-border">
    <header class="flex min-h-13 items-center justify-between gap-3 py-1.5 select-none">
      <h2 class="text-sm font-medium text-muted">{{ t('dashboard.projects.title') }}</h2>
      <RouterLink
        :to="{ name: 'projects' }"
        class="rounded-sm text-sm text-muted underline decoration-border-strong underline-offset-2 hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
      >
        {{ t('dashboard.projects.all') }}
      </RouterLink>
    </header>
    <Table
      :label="t('dashboard.projects.label')"
      class="sm:[&_:is(th,td):first-child]:pl-0 sm:[&_:is(th,td):last-child]:pr-0 max-sm:[&_tbody_tr]:px-0!"
    >
      <TableHeader>
        <TableRow>
          <TableHead>{{ t('dashboard.projects.project') }}</TableHead>
          <TableHead v-if="!clientId">{{ t('dashboard.projects.client') }}</TableHead>
          <TableHead class="w-40 max-lg:hidden!">{{ t('dashboard.projects.trend') }}</TableHead>
          <TableHead class="text-right">{{ t('dashboard.projects.choices') }}</TableHead>
          <TableHead class="text-right">{{ t('dashboard.projects.change') }}</TableHead>
          <TableHead class="text-right">{{ t('dashboard.projects.optIn') }}</TableHead>
          <TableHead class="text-right">{{ t('dashboard.projects.reject') }}</TableHead>
        </TableRow>
      </TableHeader>
      <TableBody>
        <TableLoadingRow
          v-if="!projects.data.value"
          :colspan="columns"
          :rows="3"
        />
        <TableEmptyRow
          v-else-if="rows.length === 0"
          :colspan="columns"
          :label="t('dashboard.projects.none')"
        />
        <TableRow
          v-for="{ project, to, optIn, reject, change } in rows"
          :key="project.projectId"
          class="cursor-pointer hover:bg-fill/60"
          @click="$router.push(to)"
        >
          <TableCell>
            <RouterLink
              :to="to"
              class="font-medium text-primary hover:underline"
              @click.stop
            >
              {{ project.projectName }}
            </RouterLink>
          </TableCell>
          <TableCell
            v-if="!clientId"
            :label="t('dashboard.projects.client')"
            class="text-muted max-sm:hidden!"
          >
            {{ project.clientName }}
          </TableCell>
          <TableCell class="max-lg:hidden!">
            <Sparkline
              :values="project.trend"
              from-zero
            />
          </TableCell>
          <TableCell
            :label="t('dashboard.projects.choices')"
            class="text-right font-semibold text-primary tabular-nums"
          >
            {{ format.count(project.records) }}
            <span class="font-normal text-muted sm:hidden">{{
              t('dashboard.projects.choices')
            }}</span>
          </TableCell>
          <TableCell
            :label="t('dashboard.projects.change')"
            class="text-right max-sm:hidden!"
          >
            <ChangeIndicator
              v-if="change && change.value !== 0"
              v-bind="change"
            />
            <span
              v-else
              class="text-muted"
              >–</span
            >
          </TableCell>
          <TableCell
            :label="t('dashboard.projects.optIn')"
            class="text-right tabular-nums"
          >
            {{ share(optIn) }}
            <span class="text-muted sm:hidden">{{ t('dashboard.projects.optIn') }}</span>
          </TableCell>
          <TableCell
            :label="t('dashboard.projects.reject')"
            class="text-right text-muted tabular-nums max-sm:hidden!"
          >
            {{ share(reject) }}
          </TableCell>
        </TableRow>
      </TableBody>
    </Table>
  </section>
</template>
