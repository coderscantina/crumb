<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import ServiceLogo from '~/components/projects/ServiceLogo.vue'
import { Badge } from '~/components/ui/badge'
import { Button } from '~/components/ui/button'
import { useI18n } from '~/plugins/i18n'

/**
 * One cookie, storage key or host a scan found: what it is, where that
 * came from, where it was seen, and a way to turn it into a service.
 */
const props = defineProps<{
  finding: App.Data.FindingData
  pages: number
  canAdd: boolean
  /** The catalogue service this finding belongs to, when the project lacks it. */
  known?: App.Data.CatalogEntryData | null
  /** The catalogue key being added right now. */
  adding?: string | null
}>()
const emit = defineEmits<{
  add: [finding: App.Data.FindingData]
  addKnown: [entry: App.Data.CatalogEntryData]
}>()

const { t } = useI18n()

/** On a violation the add button is the fix: outlined in the panel's tone, so it reads as part of it. */
const fixClass = computed(() =>
  props.finding.violation
    ? 'bg-destructive/10 text-primary ring-1 ring-destructive/45 ring-inset hover:bg-destructive/18'
    : undefined
)

const where = computed(() => {
  const finding = props.finding
  if (finding.type === 'cookie') return t('scans.finding.cookie', { domain: finding.scope ?? '' })
  if (finding.type === 'storage') return t(`scans.finding.storage.${finding.scope ?? 'local'}`)
  return t('scans.finding.request')
})

const when = computed(() =>
  props.finding.beforeConsent ? t('scans.finding.beforeConsent') : t('scans.finding.afterConsent')
)

const loadedBy = computed(() =>
  [...new Set(props.finding.initiators.map((url) => new URL(url).hostname))].join(', ')
)
</script>

<template>
  <li class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2 px-4 py-3">
    <div class="grid min-w-0 flex-1 basis-64 gap-1">
      <p class="flex min-w-0 flex-wrap items-baseline gap-x-2">
        <code class="font-mono text-sm font-semibold break-all text-primary select-text">{{
          finding.name
        }}</code>
        <span class="text-sm text-muted">{{ where }}</span>
      </p>
      <p
        v-if="finding.serviceName"
        class="flex items-center gap-x-2 text-sm text-primary"
      >
        <ServiceLogo
          :logo-key="finding.serviceCatalogKey"
          :name="finding.serviceName"
          size="sm"
          optional
        />
        <span>
          {{ t('scans.finding.service', { service: finding.serviceName }) }}
          <span class="text-muted">· {{ t(`projects.categories.${finding.category}`) }}</span>
        </span>
      </p>
      <p
        v-else-if="known"
        class="flex items-center gap-x-2 text-sm text-primary"
        data-known
      >
        <ServiceLogo
          :logo-key="known.key"
          :name="known.name"
          size="sm"
          optional
        />
        <span>
          {{ t('scans.finding.known', { service: known.name }) }}
          <span class="text-muted">· {{ t(`projects.categories.${known.category}`) }}</span>
        </span>
      </p>
      <p
        v-else-if="finding.source"
        class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-primary"
      >
        <Badge
          :variant="finding.source === 'ai' ? 'ai' : 'surface'"
          size="sm"
        >
          {{ t(`scans.source.${finding.source}`) }}
        </Badge>
        <span>{{ finding.vendor ?? t('scans.finding.unknownVendor') }}</span>
        <span
          v-if="finding.category"
          class="text-muted"
          >· {{ t(`projects.categories.${finding.category}`) }}</span
        >
      </p>
      <p
        v-else
        class="text-sm text-muted"
      >
        {{ t('scans.finding.unknown') }}
      </p>
      <p
        v-if="finding.description && !finding.serviceName && !known"
        class="text-sm text-muted"
      >
        {{ finding.description }}
      </p>
      <p
        v-if="finding.violation && finding.serviceName"
        class="text-sm text-destructive-foreground"
      >
        {{ t('scans.finding.notBlocked', { service: finding.serviceName }) }}
      </p>
      <p class="text-sm text-muted tabular-nums">
        {{ when }} · {{ t('scans.finding.pages', { count: finding.pages.length, total: pages }) }}
        <template v-if="loadedBy">
          · {{ t('scans.finding.loadedBy', { hosts: loadedBy }) }}</template
        >
      </p>
    </div>
    <Button
      v-if="canAdd && known"
      variant="default"
      size="sm"
      :loading="adding === known.key"
      :disabled="adding !== null && adding !== undefined && adding !== known.key"
      :class="fixClass"
      data-add-known
      @click="emit('addKnown', known)"
    >
      <Icon name="lucide:plus" />
      {{ t('scans.finding.addKnown', { service: known.name }) }}
    </Button>
    <Button
      v-else-if="canAdd && !finding.serviceKey"
      variant="outline"
      :class="fixClass"
      size="sm"
      @click="emit('add', finding)"
    >
      <Icon name="lucide:plus" />
      {{ t('scans.finding.add') }}
    </Button>
  </li>
</template>
