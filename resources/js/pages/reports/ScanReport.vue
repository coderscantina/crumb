<script setup lang="ts">
import { useQuery } from '@tanstack/vue-query'

import { api } from '~/api'
import Icon from '~/components/Icon.vue'
import FindingRow from '~/components/scans/FindingRow.vue'
import { Button } from '~/components/ui/button'
import { EmptyState } from '~/components/ui/empty-state'
import { Skeleton } from '~/components/ui/skeleton'
import { useColorMode } from '~/composables/useColorMode'
import { useFormat } from '~/composables/useFormat'
import { usePageMeta } from '~/composables/usePageMeta'
import { appConfig } from '~/lib/app-config'
import { useI18n } from '~/plugins/i18n'

/**
 * One finished scan as a report a client opens from a link, without an
 * account: when it ran, how many pages each pass observed, what it found and
 * what changed since the scan before. A scan that missed a page says it is
 * inconclusive instead of reporting nothing found. The link's expiry and signature are the
 * credential; they are passed on to the API unchanged.
 */
const { t } = useI18n()
const { dateTime, date } = useFormat()
const route = useRoute()
const { isDark, setMode } = useColorMode()

const scanId = computed(() => String(route.params.scan))
const signature = computed(() => ({
  expires: String(route.query.expires ?? ''),
  signature: String(route.query.signature ?? ''),
}))

const report = useQuery({
  queryKey: computed(() => ['scan-report', scanId.value, signature.value]),
  queryFn: () => api.scanReports.show(scanId.value, signature.value),
  retry: false,
})

usePageMeta(() => ({
  title: report.data.value
    ? t('scans.report.pageTitle', { project: report.data.value.projectName })
    : t('scans.report.title'),
}))

const data = computed(() => report.data.value ?? null)
const findings = computed(() => data.value?.findings ?? [])
const violations = computed(() => findings.value.filter((finding) => finding.violation))
const uncovered = computed(() =>
  findings.value.filter((finding) => !finding.violation && finding.serviceKey === null)
)
const covered = computed(() =>
  findings.value.filter((finding) => !finding.violation && finding.serviceKey !== null)
)
const pages = computed(() => data.value?.pages.length ?? 0)

/** A link that is no longer good reads the same whether it expired or was changed. */
const refused = computed(() => {
  const status = (report.error.value as { status?: number } | null)?.status
  return status === 403 || status === 404
})

const item = (change: App.Data.ScanReportItemData) => {
  if (change.type === 'cookie') return t('scans.finding.cookie', { domain: change.scope ?? '' })
  if (change.type === 'storage') return t(`scans.finding.storage.${change.scope ?? 'local'}`)
  return t('scans.finding.request')
}
</script>

<template>
  <div class="mx-auto grid max-w-3xl gap-6 px-4 pt-6 pb-16 sm:px-6 sm:pt-10">
    <header class="flex items-center justify-between gap-3">
      <div class="flex items-center gap-2.5 font-semibold text-primary select-none">
        <component
          :is="appConfig.brand.logo"
          v-if="appConfig.brand.logo"
          class="size-6"
        />
        {{ appConfig.brand.name }}
      </div>
      <Button
        variant="ghost"
        size="icon"
        :aria-label="t('colorMode.label')"
        @click="setMode(isDark ? 'light' : 'dark')"
      >
        <Icon :name="isDark ? 'lucide:sun' : 'lucide:moon'" />
      </Button>
    </header>

    <EmptyState
      v-if="report.isError.value"
      :icon="refused ? 'lucide:link-2-off' : 'lucide:triangle-alert'"
      :tone="refused ? 'empty' : 'error'"
      :title="refused ? t('scans.report.refused.title') : t('scans.report.error')"
      :description="refused ? t('scans.report.refused.description') : undefined"
    >
      <Button
        v-if="!refused"
        variant="primary"
        @click="report.refetch()"
      >
        {{ t('errorBoundary.retry') }}
      </Button>
    </EmptyState>

    <div
      v-else-if="!data"
      class="grid gap-3"
      aria-busy="true"
    >
      <Skeleton class="h-24 rounded-panel" />
      <Skeleton class="h-48 rounded-panel" />
    </div>

    <template v-else>
      <section
        class="grid gap-1"
        data-scan-report
      >
        <p class="text-sm font-medium text-muted">{{ t('scans.report.title') }}</p>
        <h1 class="text-2xl font-semibold text-balance text-primary">{{ data.projectName }}</h1>
        <p class="text-sm text-pretty text-muted">
          {{ data.clientName }} · {{ data.domains.join(', ') }}
        </p>
        <p class="mt-2 text-primary tabular-nums">
          {{ t('scans.report.ran', { date: dateTime(data.finishedAt), pages, count: pages }) }}
        </p>
        <ul
          class="grid gap-0.5 text-sm text-muted tabular-nums"
          data-report-coverage
        >
          <li
            v-for="pass in data.coverage"
            :key="pass.pass"
            :class="pass.observed < pass.total ? 'font-medium text-warning' : undefined"
          >
            {{
              t(`scans.report.coverage.${pass.pass}`, {
                observed: pass.observed,
                total: pass.total,
              })
            }}
          </li>
        </ul>
      </section>

      <section
        v-if="violations.length > 0"
        class="overflow-hidden rounded-panel border border-destructive/30 bg-destructive/8"
      >
        <header class="grid gap-1 border-b border-destructive/30 px-4 py-3">
          <h2 class="text-base font-semibold text-primary">
            {{ t('scans.violations.title', { count: violations.length }) }}
          </h2>
          <p class="text-sm text-primary/72">{{ t('scans.violations.description') }}</p>
        </header>
        <ul class="divide-y divide-destructive/20">
          <FindingRow
            v-for="finding in violations"
            :key="finding.id"
            :finding="finding"
            :pages="pages"
            :can-add="false"
          />
        </ul>
      </section>
      <p
        v-else-if="data.complete"
        class="flex items-center gap-2.5 rounded-panel border border-panel-border bg-panel px-4.5 py-3.5 font-medium text-primary"
      >
        <Icon
          name="lucide:check"
          class="text-success"
        />
        {{ t('scans.violations.none') }}
      </p>
      <p
        v-else
        class="flex items-start gap-2.5 rounded-panel border border-panel-border bg-panel px-4.5 py-3.5 font-medium text-pretty text-primary"
        data-report-inconclusive
      >
        <Icon
          name="lucide:triangle-alert"
          class="mt-0.5 shrink-0 text-warning"
        />
        {{ t('scans.violations.inconclusive') }}
      </p>

      <section
        class="grid gap-2 rounded-panel border border-panel-border bg-panel px-4 py-3"
        data-report-changes
      >
        <h2 class="text-sm font-semibold text-primary">{{ t('scans.report.changes.title') }}</h2>
        <p
          v-if="data.previousFinishedAt === null"
          class="text-sm text-muted"
        >
          {{ t('scans.report.changes.first') }}
        </p>
        <template v-else>
          <p class="text-sm text-muted">
            {{ t('scans.report.changes.since', { date: date(data.previousFinishedAt) }) }}
            <template v-if="data.previousViolations !== data.violations">
              {{
                t('scans.report.changes.violations', {
                  before: data.previousViolations ?? 0,
                  now: data.violations,
                })
              }}
            </template>
          </p>
          <p
            v-if="data.appeared.length === 0 && data.gone.length === 0"
            class="text-sm text-primary"
          >
            {{ t('scans.report.changes.none') }}
          </p>
          <ul
            v-else
            class="grid gap-1 text-sm"
          >
            <li
              v-for="change in data.appeared"
              :key="`new-${change.type}-${change.name}-${change.scope}`"
              class="flex flex-wrap items-baseline gap-x-2"
            >
              <span
                class="font-medium"
                :class="change.violation ? 'text-destructive' : 'text-primary'"
                >{{ t('scans.report.changes.appeared') }}</span
              >
              <code class="font-mono font-semibold break-all text-primary select-text">{{
                change.name
              }}</code>
              <span class="text-muted">{{ item(change) }}</span>
            </li>
            <li
              v-for="change in data.gone"
              :key="`gone-${change.type}-${change.name}-${change.scope}`"
              class="flex flex-wrap items-baseline gap-x-2"
            >
              <span class="font-medium text-muted">{{ t('scans.report.changes.gone') }}</span>
              <code class="font-mono font-semibold break-all text-primary select-text">{{
                change.name
              }}</code>
              <span class="text-muted">{{ item(change) }}</span>
            </li>
          </ul>
        </template>
      </section>

      <section
        v-if="uncovered.length > 0"
        class="overflow-hidden rounded-panel border border-panel-border bg-panel"
      >
        <header class="grid gap-0.5 border-b border-border px-4 py-3">
          <h2 class="text-sm font-semibold text-primary">
            {{ t('scans.uncovered.title', { count: uncovered.length }) }}
          </h2>
          <p class="text-sm text-muted">{{ t('scans.report.uncovered') }}</p>
        </header>
        <ul class="divide-y divide-border/60">
          <FindingRow
            v-for="finding in uncovered"
            :key="finding.id"
            :finding="finding"
            :pages="pages"
            :can-add="false"
          />
        </ul>
      </section>

      <details
        v-if="covered.length > 0"
        class="group overflow-hidden rounded-panel border border-panel-border bg-panel"
      >
        <summary
          class="flex cursor-pointer items-center justify-between gap-3 px-4 py-3 text-sm font-semibold text-primary select-none"
        >
          {{ t('scans.covered.title', { count: covered.length }) }}
          <Icon
            name="lucide:chevron-down"
            class="text-muted transition-transform duration-100 group-open:rotate-180 motion-reduce:transition-none"
          />
        </summary>
        <ul class="divide-y divide-border/60 border-t border-border">
          <FindingRow
            v-for="finding in covered"
            :key="finding.id"
            :finding="finding"
            :pages="pages"
            :can-add="false"
          />
        </ul>
      </details>

      <details class="group overflow-hidden rounded-panel border border-panel-border bg-panel">
        <summary
          class="flex cursor-pointer items-center justify-between gap-3 px-4 py-3 text-sm font-semibold text-primary select-none"
        >
          {{ t('scans.report.pages', { count: pages }) }}
          <Icon
            name="lucide:chevron-down"
            class="text-muted transition-transform duration-100 group-open:rotate-180 motion-reduce:transition-none"
          />
        </summary>
        <ul class="grid gap-1 border-t border-border px-4 py-3 text-sm">
          <li
            v-for="url in data.pages"
            :key="url"
            class="break-all text-primary select-text"
          >
            {{ url }}
          </li>
        </ul>
      </details>

      <section
        v-if="data.errors.length > 0"
        class="grid gap-2 rounded-panel border border-warning/30 bg-warning/8 px-4 py-3"
      >
        <h2 class="text-sm font-semibold text-primary">
          {{ t('scans.errors.title', { count: data.errors.length }) }}
        </h2>
        <ul class="grid gap-1 text-sm text-primary/72">
          <li
            v-for="(error, index) in data.errors"
            :key="index"
            class="break-words select-text"
          >
            <span
              v-if="error.url"
              class="font-medium text-primary"
              >{{ error.url }}</span
            >
            · {{ error.message }}
          </li>
        </ul>
      </section>

      <p class="text-sm text-pretty text-muted">
        {{ t('scans.report.footer', { date: date(data.expiresAt) }) }}
      </p>
    </template>
  </div>
</template>
