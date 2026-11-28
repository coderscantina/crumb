<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import { Badge } from '~/components/ui/badge'
import { Button } from '~/components/ui/button'
import { useAiStream } from '~/composables/useAiStream'
import { useI18n } from '~/plugins/i18n'

/**
 * The scan in plain words, for the agency to pass on or for the client to
 * read (decision 0012). Written by a model on request and never stored.
 */
const props = defineProps<{ scanId: string }>()

const { t } = useI18n()
const { content, error, isStreaming, run } = useAiStream('scans.explain')

watch(
  () => props.scanId,
  () => {
    content.value = ''
  }
)
</script>

<template>
  <section class="grid gap-3 rounded-panel border border-panel-border bg-panel p-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h3 class="text-sm font-semibold text-primary">{{ t('scans.explain.title') }}</h3>
      <Button
        variant="outline"
        size="sm"
        :loading="isStreaming"
        @click="run({ scanId })"
      >
        <Icon name="lucide:sparkles" />
        {{ content ? t('scans.explain.again') : t('scans.explain.action') }}
      </Button>
    </div>
    <p
      v-if="content"
      class="text-sm whitespace-pre-line text-primary select-text"
      aria-live="polite"
    >
      {{ content }}
    </p>
    <p
      v-if="content && !isStreaming"
      class="flex items-center gap-2 text-sm text-muted"
    >
      <Badge
        variant="ai"
        size="sm"
        class="shrink-0"
        >{{ t('scans.explain.badge') }}</Badge
      >
      {{ t('scans.explain.check') }}
    </p>
    <p
      v-if="error"
      class="text-sm text-destructive-foreground"
    >
      {{ error }}
    </p>
  </section>
</template>
