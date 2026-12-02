<script setup lang="ts">
import StatPanel from '~/components/stats/StatPanel.vue'
import { Badge } from '~/components/ui/badge'
import { Skeleton } from '~/components/ui/skeleton'
import { SimpleTooltip } from '~/components/ui/tooltip'
import { useFormat } from '~/composables/useFormat'
import { useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/** The latest publishes, newest first, and which of them asked visitors again. */
const props = defineProps<{ projectId: string }>()

const { t } = useI18n()
const { dateTime, relative } = useFormat()
const history = useReactiveQuery('projects.publications', () => ({ projectId: props.projectId }), {
  list: true,
})

/** A publish asked again when its scope version moved past the one before it. */
const rows = computed(() => {
  const list = history.data.value ?? []
  return list.map((publication, index) => {
    const before = list.slice(index + 1).find((older) => older.status === 'published')
    const asked =
      publication.status === 'published' &&
      before !== undefined &&
      before.scopeVersion !== publication.scopeVersion
    return { publication, asked }
  })
})
</script>

<template>
  <StatPanel :title="t('projects.history.title')">
    <div
      v-if="history.isPending.value"
      class="grid gap-3"
      aria-busy="true"
    >
      <Skeleton class="h-10" />
      <Skeleton class="h-10" />
    </div>
    <p
      v-else-if="history.isError.value"
      class="text-muted"
    >
      {{ t('projects.history.error') }}
    </p>
    <p
      v-else-if="rows.length === 0"
      class="text-muted"
    >
      {{ t('projects.history.empty') }}
    </p>
    <ol
      v-else
      class="-my-2.5 max-h-80 divide-y divide-border/60 overflow-y-auto"
    >
      <li
        v-for="{ publication, asked } in rows"
        :key="publication.id"
        class="grid gap-0.5 py-2.5"
      >
        <span class="flex flex-wrap items-center gap-x-2 gap-y-1">
          <span class="font-medium text-primary tabular-nums">
            {{
              publication.configVersion !== null
                ? t('projects.state.live', { version: publication.configVersion })
                : t('projects.history.request')
            }}
          </span>
          <Badge
            v-if="publication.status !== 'published'"
            :variant="publication.status === 'pending' ? 'warning' : 'surface'"
            size="sm"
          >
            {{ t(`projects.history.status.${publication.status}`) }}
          </Badge>
          <span
            v-if="asked"
            class="text-sm text-muted"
          >
            {{ t('projects.history.askedAgain') }}
          </span>
        </span>
        <span class="text-sm text-muted">
          {{
            publication.requestedBy ??
            (publication.system ? t('projects.history.byCrumb') : t('projects.publish.someone'))
          }}
          <template v-if="publication.decidedBy"
            >· {{ t('projects.history.decidedBy', { name: publication.decidedBy }) }}</template
          >
          ·
          <SimpleTooltip :tooltip="dateTime(publication.publishedAt ?? publication.createdAt)">
            <span class="tabular-nums">{{
              relative(publication.publishedAt ?? publication.createdAt)
            }}</span>
          </SimpleTooltip>
        </span>
        <span
          v-for="(version, name) in publication.updates"
          :key="name"
          class="text-sm text-pretty text-primary"
          data-catalog-update
        >
          {{ t('projects.history.updated', { name, version }) }}
        </span>
        <p
          v-if="publication.askAgainReason"
          class="mt-1 border-l-2 border-border pl-2.5 text-sm text-pretty break-words whitespace-pre-line text-primary"
          data-ask-again-reason
        >
          {{ t('projects.history.askAgainReason', { reason: publication.askAgainReason }) }}
        </p>
        <p
          v-if="publication.declineReason"
          class="mt-1 border-l-2 border-border pl-2.5 text-sm text-pretty break-words whitespace-pre-line text-primary"
          data-decline-reason
        >
          {{ publication.declineReason }}
        </p>
      </li>
    </ol>
  </StatPanel>
</template>
