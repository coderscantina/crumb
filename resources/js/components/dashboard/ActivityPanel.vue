<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import StatPanel from '~/components/stats/StatPanel.vue'
import { Skeleton } from '~/components/ui/skeleton'
import { useFormat } from '~/composables/useFormat'
import { projectRoute } from '~/lib/project-routes'
import { useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * What happened last: versions that went live and scans that ended, newest
 * first, grouped by day. Each row links to the publish history or the scan
 * it names.
 */
const props = defineProps<{ clientId?: string }>()

const { t } = useI18n()
const { date, time } = useFormat()

const activity = useReactiveQuery(
  'projects.activity',
  () => ({ clientId: props.clientId ?? null }),
  { list: true }
)

function sentence(entry: App.Data.ProjectActivityData) {
  if (entry.type === 'publish') {
    return entry.by
      ? t('dashboard.activity.publishBy', { version: entry.version, name: entry.by })
      : t('dashboard.activity.publish', { version: entry.version })
  }
  if (entry.failed) return t('dashboard.activity.scanFailed')
  const count = entry.violations ?? 0
  return count === 0
    ? t('dashboard.activity.scanClean')
    : t('dashboard.activity.scanViolations', { count })
}

/** Only what went wrong gets a colour. */
const tone = (entry: App.Data.ProjectActivityData) =>
  entry.failed || (entry.violations ?? 0) > 0 ? 'text-destructive' : 'text-muted'

const days = computed(() => {
  const groups: Array<{ day: string; entries: App.Data.ProjectActivityData[] }> = []
  for (const entry of activity.data.value ?? []) {
    const day = date(entry.at, {
      dateStyle: undefined,
      weekday: 'long',
      day: 'numeric',
      month: 'long',
    })
    const group = groups.at(-1)
    if (group?.day === day) group.entries.push(entry)
    else groups.push({ day, entries: [entry] })
  }
  return groups
})
</script>

<template>
  <StatPanel :title="t('dashboard.activity.title')">
    <div class="relative lg:h-full lg:min-h-56">
      <div class="scroll-fade-y max-lg:max-h-96 lg:absolute lg:inset-0">
        <div
          v-if="!activity.data.value"
          class="grid gap-3"
        >
          <Skeleton
            v-for="row in 4"
            :key="row"
            class="h-10 w-full"
          />
        </div>
        <p
          v-else-if="days.length === 0"
          class="text-base text-muted"
        >
          {{ t('dashboard.activity.none') }}
        </p>
        <div
          v-else
          class="grid gap-3"
        >
          <section
            v-for="group in days"
            :key="group.day"
            class="grid gap-1.5"
          >
            <h3 class="text-sm text-muted select-none">{{ group.day }}</h3>
            <ul class="grid gap-2">
              <li
                v-for="entry in group.entries"
                :key="entry.id"
              >
                <RouterLink
                  :to="projectRoute(entry.projectId, entry.type === 'scan' ? 'scans' : 'overview')"
                  class="group flex items-start gap-2 rounded-sm text-base focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                >
                  <Icon
                    :name="entry.type === 'publish' ? 'lucide:rocket' : 'lucide:scan-search'"
                    size="16"
                    class="mt-1 shrink-0"
                    :class="tone(entry)"
                    aria-hidden="true"
                  />
                  <span class="grid min-w-0 flex-1">
                    <span class="truncate font-semibold text-primary group-hover:underline">
                      {{ entry.projectName }}
                    </span>
                    <span class="truncate text-sm text-foreground">{{ sentence(entry) }}</span>
                  </span>
                  <time
                    :datetime="entry.at"
                    class="shrink-0 text-sm text-muted tabular-nums"
                  >
                    {{ time(entry.at) }}
                  </time>
                </RouterLink>
              </li>
            </ul>
          </section>
        </div>
      </div>
    </div>
  </StatPanel>
</template>
