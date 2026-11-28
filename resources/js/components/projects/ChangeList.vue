<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import { describeChange, describeDiff } from '~/lib/publish-changes'
import { useI18n } from '~/plugins/i18n'

/**
 * What a publish changes for visitors, one line each. A changed text or
 * link opens to its old and new value. `limit` shortens a long list to its
 * first lines and says how many follow.
 */
const props = defineProps<{ changes: App.Data.PublishChangeData[]; limit?: number }>()

const { t } = useI18n()

const lines = computed(() =>
  props.changes.map((change) => ({
    ...describeChange(change, t),
    asksAgain: change.asksAgain,
    diffs: change.diffs.map((diff) => ({ ...diff, label: describeDiff(diff, t) })),
  }))
)
const shown = computed(() => (props.limit ? lines.value.slice(0, props.limit) : lines.value))
</script>

<template>
  <ul class="grid gap-2">
    <li
      v-for="(line, index) in shown"
      :key="index"
      class="grid gap-1"
    >
      <div class="flex items-start gap-2.5">
        <Icon
          :name="line.icon"
          class="mt-1 shrink-0 text-muted"
          aria-hidden="true"
        />
        <span class="min-w-0 flex-1 text-primary">{{ line.text }}</span>
        <span
          v-if="line.asksAgain"
          class="mt-0.5 shrink-0 text-sm text-muted"
        >
          {{ t('projects.changes.asksAgain') }}
        </span>
      </div>
      <details
        v-if="line.diffs.length > 0"
        class="group pl-6.5"
        data-change-diffs
      >
        <summary
          class="w-fit cursor-pointer list-none rounded-sm text-sm font-medium text-muted select-none hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring [&::-webkit-details-marker]:hidden"
        >
          <Icon
            name="lucide:chevron-right"
            class="inline align-[-2px] transition-transform group-open:rotate-90 motion-reduce:transition-none"
            aria-hidden="true"
          />
          {{ t('projects.changes.details') }}
        </summary>
        <dl class="mt-2 grid gap-3">
          <div
            v-for="diff in line.diffs"
            :key="diff.key"
            class="grid gap-1"
          >
            <dt class="text-sm font-medium text-primary">{{ diff.label }}</dt>
            <dd class="grid gap-1 text-sm sm:grid-cols-[auto_1fr] sm:gap-x-3">
              <span class="text-muted select-none">{{ t('projects.changes.before') }}</span>
              <span class="min-w-0 text-pretty break-words text-muted">{{
                diff.from ?? t('projects.changes.unset')
              }}</span>
              <span class="text-muted select-none">{{ t('projects.changes.after') }}</span>
              <span class="min-w-0 text-pretty break-words text-primary">{{
                diff.to ?? t('projects.changes.unset')
              }}</span>
            </dd>
          </div>
        </dl>
      </details>
    </li>
    <li
      v-if="shown.length < lines.length"
      class="pl-6.5 text-sm text-muted"
    >
      {{ t('projects.changes.more', { count: lines.length - shown.length }) }}
    </li>
  </ul>
</template>
