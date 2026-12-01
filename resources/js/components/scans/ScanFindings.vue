<script setup lang="ts">
import { ValidationError } from '@kit/reactive-vue'

import Icon from '~/components/Icon.vue'
import SectionError from '~/components/projects/SectionError.vue'
import ServiceDialog from '~/components/projects/ServiceDialog.vue'
import ExplainScan from '~/components/scans/ExplainScan.vue'
import FindingRow from '~/components/scans/FindingRow.vue'
import { Button } from '~/components/ui/button'
import { Skeleton } from '~/components/ui/skeleton'
import { useAuth } from '~/composables/useAuth'
import { useProjectAccess } from '~/composables/useProjectAccess'
import { hasAbilityRequirement } from '~/lib/access-control'
import { useReactiveMutation, useReactiveQuery } from '~/lib/reactive'
import { runtimeConfig } from '~/lib/runtime-config'
import { catalogEntryFor, entryForProject } from '~/lib/service-catalog'
import { useI18n } from '~/plugins/i18n'

/**
 * What one scan found, in three groups: set before consent without being
 * necessary (violations), not covered by any service (suggestions), and
 * covered. A finding becomes a service in a click, prefilled from what the
 * Open Cookie Database or an AI suggestion says about it.
 */
const props = defineProps<{ scanId: string; project: App.Data.ProjectData }>()

const { t } = useI18n()
const auth = useAuth()
const access = useProjectAccess(() => props.project)

const data = useReactiveQuery('scans.findings', () => ({ scanId: props.scanId }))
const services = useReactiveQuery('projects.services', () => ({ projectId: props.project.id }), {
  enabled: access.canEdit,
})
const catalog = useReactiveQuery('services.catalog', undefined, { enabled: access.canEdit })
const suggest = useReactiveMutation('scans.suggest')
const create = useReactiveMutation('services.create')

/**
 * The catalogue service a finding belongs to, when the project does not
 * have it yet. Adding it covers every finding of that service at once.
 */
const known = (finding: App.Data.FindingData): App.Data.CatalogEntryData | null => {
  if (finding.serviceKey !== null || !services.data.value) return null
  const entry = catalogEntryFor(finding, catalog.data.value ?? [])
  const taken = services.data.value.services.some(
    (service) => service.key === entry?.key || service.catalogKey === entry?.key
  )
  return entry && !taken ? entryForProject(entry, props.project) : null
}

/** The catalogue key being added, so only its buttons show the spinner. */
const adding = ref<string | null>(null)

const addKnown = (entry: App.Data.CatalogEntryData) => {
  const category = services.data.value?.categories.find(
    (candidate) => candidate.key === entry.category
  )
  if (!category || adding.value) return
  // One of the site's own cookies on a project without a privacy policy: the dialog asks for it.
  if (entry.privacyPolicyUrl === '') {
    draft.value = entry
    draftCatalogKey.value = entry.key
    dialogOpen.value = true
    return
  }
  adding.value = entry.key
  create.mutate(
    { ...entry, projectId: props.project.id, categoryId: category.id, catalogKey: entry.key },
    { onSettled: () => (adding.value = null) }
  )
}

const findings = computed(() => data.data.value?.findings ?? [])
const pages = computed(() => data.data.value?.scan.pages ?? 0)
const violations = computed(() => findings.value.filter((finding) => finding.violation))
const uncovered = computed(() =>
  findings.value.filter((finding) => !finding.violation && finding.serviceKey === null)
)
const covered = computed(() =>
  findings.value.filter((finding) => !finding.violation && finding.serviceKey !== null)
)
const errors = computed(() => data.data.value?.scan.errors ?? [])
/** The scan counted violations but kept no finding rows to show for them. */
const detailsMissing = computed(
  () => findings.value.length === 0 && (data.data.value?.scan.violations ?? 0) > 0
)

const unexplained = (list: App.Data.FindingData[]) =>
  list.some((finding) => finding.serviceKey === null && finding.source === null)

/** The button sits on the first group that has something no source explains. */
const suggestOn = computed<'violations' | 'uncovered' | null>(() => {
  const allowed =
    runtimeConfig.features.ai &&
    access.isAgency.value &&
    access.canEdit.value &&
    hasAbilityRequirement(auth.me.value, 'ai.use')
  if (!allowed) return null
  if (unexplained(violations.value)) return 'violations'
  return unexplained(uncovered.value) ? 'uncovered' : null
})
const suggestError = computed(() =>
  suggest.error.value instanceof ValidationError ? suggest.error.value.first('scanId') : undefined
)

const dialogOpen = ref(false)
const draft = ref<App.Data.CatalogEntryData | null>(null)
const draftCatalogKey = ref<string | null>(null)

const keyOf = (text: string) =>
  `s-${text
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '')}`.slice(0, 32)

const add = (finding: App.Data.FindingData) => {
  const label = finding.vendor ?? finding.name
  draftCatalogKey.value = null
  draft.value = {
    key: keyOf(label),
    name: label,
    vendor: finding.vendor ?? '',
    category: finding.category ?? 'functional',
    description: finding.description ?? '',
    privacyPolicyUrl: finding.privacyPolicyUrl ?? '',
    hosts: finding.type === 'request' ? [finding.name] : [],
    cookies:
      finding.type === 'cookie'
        ? [
            {
              name: finding.name,
              retentionDays: finding.lifetime === null ? null : Math.ceil(finding.lifetime / 86400),
            },
          ]
        : [],
    storage:
      finding.type === 'storage'
        ? [{ type: finding.scope === 'session' ? 'session' : 'local', key: finding.name }]
        : [],
    consentMode: [],
  }
  dialogOpen.value = true
}
</script>

<template>
  <SectionError
    v-if="data.isError.value && !data.data.value"
    :title="t('scans.findingsError')"
    @retry="data.refetch()"
  />

  <div
    v-else-if="!data.data.value"
    class="grid gap-3"
  >
    <Skeleton class="h-24 rounded-panel" />
    <Skeleton class="h-48 rounded-panel" />
  </div>

  <template v-else>
    <section
      v-if="violations.length > 0"
      class="overflow-hidden rounded-panel border border-destructive/30 bg-destructive/8"
    >
      <header
        class="flex flex-wrap items-start justify-between gap-3 border-b border-destructive/30 px-4 py-3"
      >
        <div class="grid min-w-0 flex-1 basis-64 gap-1">
          <h3 class="text-base font-semibold text-primary">
            {{ t('scans.violations.title', { count: violations.length }) }}
          </h3>
          <p class="text-sm text-primary/72">{{ t('scans.violations.description') }}</p>
        </div>
        <Button
          v-if="suggestOn === 'violations'"
          variant="outline"
          size="sm"
          :loading="suggest.isPending.value"
          @click="suggest.mutate({ scanId })"
        >
          <Icon name="lucide:sparkles" />
          {{ t('scans.uncovered.suggest') }}
        </Button>
      </header>
      <p
        v-if="suggestError && suggestOn === 'violations'"
        class="px-4 pt-3 text-sm text-destructive-foreground"
      >
        {{ suggestError }}
      </p>
      <ul class="divide-y divide-destructive/20">
        <FindingRow
          v-for="finding in violations"
          :key="finding.id"
          :finding="finding"
          :pages="pages"
          :can-add="access.canEdit.value"
          :known="known(finding)"
          :adding="adding"
          @add="add"
          @add-known="addKnown"
        />
      </ul>
    </section>
    <section
      v-else-if="detailsMissing"
      class="grid gap-1 rounded-panel border border-warning/30 bg-warning/8 px-4 py-3"
      data-findings-missing
    >
      <h3 class="text-base font-semibold text-primary">
        {{ t('scans.violations.title', { count: data.data.value.scan.violations }) }}
      </h3>
      <p class="text-sm text-primary/72">{{ t('scans.violations.missing') }}</p>
    </section>
    <p
      v-else-if="errors.length > 0"
      class="flex items-start gap-2.5 rounded-panel border border-panel-border bg-panel px-4.5 py-3.5 font-medium text-pretty text-primary"
    >
      <Icon
        name="lucide:triangle-alert"
        class="mt-0.5 shrink-0 text-warning"
      />
      {{ t('scans.violations.inconclusive') }}
    </p>
    <p
      v-else
      class="flex items-center gap-2.5 rounded-panel border border-panel-border bg-panel px-4.5 py-3.5 font-medium text-primary"
    >
      <Icon
        name="lucide:check"
        class="text-success"
      />
      {{ t('scans.violations.none') }}
    </p>

    <section
      v-if="uncovered.length > 0"
      class="overflow-hidden rounded-panel border border-panel-border bg-panel"
    >
      <header
        class="flex flex-wrap items-center justify-between gap-3 border-b border-border px-4 py-3"
      >
        <div class="grid gap-0.5">
          <h3 class="text-sm font-semibold text-primary">
            {{ t('scans.uncovered.title', { count: uncovered.length }) }}
          </h3>
          <p class="text-sm text-muted">{{ t('scans.uncovered.description') }}</p>
        </div>
        <Button
          v-if="suggestOn === 'uncovered'"
          variant="outline"
          size="sm"
          :loading="suggest.isPending.value"
          @click="suggest.mutate({ scanId })"
        >
          <Icon name="lucide:sparkles" />
          {{ t('scans.uncovered.suggest') }}
        </Button>
      </header>
      <p
        v-if="suggestError && suggestOn === 'uncovered'"
        class="px-4 pt-3 text-sm text-destructive-foreground"
      >
        {{ suggestError }}
      </p>
      <ul class="divide-y divide-border/60">
        <FindingRow
          v-for="finding in uncovered"
          :key="finding.id"
          :finding="finding"
          :pages="pages"
          :can-add="access.canEdit.value"
          :known="known(finding)"
          :adding="adding"
          @add="add"
          @add-known="addKnown"
        />
      </ul>
    </section>

    <ExplainScan
      v-if="runtimeConfig.features.ai && findings.length > 0"
      :scan-id="scanId"
    />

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

    <section
      v-if="errors.length > 0"
      class="grid gap-2 rounded-panel border border-warning/30 bg-warning/8 px-4 py-3"
    >
      <h3 class="text-sm font-semibold text-primary">
        {{ t('scans.errors.title', { count: errors.length }) }}
      </h3>
      <ul class="grid gap-1 text-sm text-primary/72">
        <li
          v-for="(error, index) in errors"
          :key="index"
          class="break-words select-text"
        >
          <span
            v-if="error.url"
            class="font-medium text-primary"
            >{{ error.url }}</span
          >
          <template v-if="error.pass"> · {{ t(`scans.pass.${error.pass}`) }}</template>
          · {{ error.message }}
        </li>
      </ul>
    </section>

    <ServiceDialog
      v-if="services.data.value"
      v-model:open="dialogOpen"
      :project-id="project.id"
      :categories="services.data.value.categories"
      :service="null"
      :draft="draft"
      :draft-catalog-key="draftCatalogKey"
    />
  </template>
</template>
