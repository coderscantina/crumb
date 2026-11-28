<script setup lang="ts">
import { Badge } from '~/components/ui/badge'
import { useFormat } from '~/composables/useFormat'
import { useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/** The latest publishes, newest first, and which of them asked visitors again. */
const props = defineProps<{ projectId: string }>()

const { t } = useI18n()
const { dateTime } = useFormat()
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
  <section class="grid content-start gap-2">
    <h3 class="text-sm font-medium text-primary">{{ t('projects.history.title') }}</h3>
    <p
      v-if="!history.isPending.value && rows.length === 0"
      class="text-sm text-muted"
    >
      {{ t('projects.history.empty') }}
    </p>
    <ol
      v-else
      class="divide-y divide-border/60 rounded-panel border border-panel-border bg-panel"
    >
      <li
        v-for="{ publication, asked } in rows"
        :key="publication.id"
        class="grid gap-0.5 px-4 py-2.5 text-sm"
      >
        <span class="flex items-center gap-2">
          <span
            v-if="publication.configVersion !== null"
            class="font-medium text-primary tabular-nums"
          >
            {{ t('projects.state.live', { version: publication.configVersion }) }}
          </span>
          <Badge
            v-if="publication.status !== 'published'"
            :variant="publication.status === 'pending' ? 'warning' : 'default'"
            size="sm"
          >
            {{ t(`projects.history.status.${publication.status}`) }}
          </Badge>
          <span
            v-if="asked"
            class="text-muted"
          >
            {{ t('projects.history.askedAgain') }}
          </span>
        </span>
        <span class="text-muted">
          {{ publication.requestedBy ?? '–' }}
          <template v-if="publication.decidedBy"
            >· {{ t('projects.history.decidedBy', { name: publication.decidedBy }) }}</template
          >
          · {{ dateTime(publication.publishedAt ?? publication.createdAt) }}
        </span>
      </li>
    </ol>
  </section>
</template>
