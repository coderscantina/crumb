<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import { Badge } from '~/components/ui/badge'
import { describeChange } from '~/lib/publish-changes'
import { useI18n } from '~/plugins/i18n'

/**
 * What a publish changes for visitors, one line each. `limit` shortens a
 * long list to its first lines and says how many follow.
 */
const props = defineProps<{ changes: App.Data.PublishChangeData[]; limit?: number }>()

const { t } = useI18n()

const lines = computed(() =>
  props.changes.map((change) => ({ ...describeChange(change, t), asksAgain: change.asksAgain }))
)
const shown = computed(() => (props.limit ? lines.value.slice(0, props.limit) : lines.value))
</script>

<template>
  <ul class="grid gap-2">
    <li
      v-for="(line, index) in shown"
      :key="index"
      class="flex items-start gap-2.5"
    >
      <Icon
        :name="line.icon"
        class="mt-1 shrink-0 text-muted"
        aria-hidden="true"
      />
      <span class="min-w-0 flex-1 text-primary">{{ line.text }}</span>
      <Badge
        v-if="line.asksAgain"
        variant="warning"
        size="sm"
        class="mt-0.5 shrink-0"
      >
        {{ t('projects.changes.asksAgain') }}
      </Badge>
    </li>
    <li
      v-if="shown.length < lines.length"
      class="pl-6.5 text-sm text-muted"
    >
      {{ t('projects.changes.more', { count: lines.length - shown.length }) }}
    </li>
  </ul>
</template>
