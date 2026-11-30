<script setup lang="ts">
import { useClipboard } from '@vueuse/core'

import Icon from '~/components/Icon.vue'
import { Button } from '~/components/ui/button'
import { useI18n } from '~/plugins/i18n'

/**
 * Code a person copies into a site: the text, selectable, and a copy button
 * that confirms in place. One line wraps; a block of several lines keeps its
 * indentation and scrolls inside a fixed height. `label` names what is copied
 * for screen readers.
 */
const props = defineProps<{ code: string; label: string }>()

const { t } = useI18n()
const block = computed(() => props.code.includes('\n'))
const { copy, copied } = useClipboard({ copiedDuring: 1600, legacy: true })

// Both labels share one cell, so the button keeps its width when it confirms.
const labels = computed(() => [
  { text: t('actions.copy'), shown: !copied.value },
  { text: t('projects.embed.copied'), shown: copied.value },
])
</script>

<template>
  <div class="flex items-start gap-1 rounded-control bg-input py-1.5 pr-1.5 pl-3">
    <pre
      class="min-w-0 flex-1 self-center py-1 font-mono text-sm text-primary select-text"
      :class="
        block
          ? 'max-h-56 overflow-auto rounded-sm [contain:inline-size] focus-visible:outline-2 focus-visible:outline-ring'
          : 'break-all whitespace-pre-wrap'
      "
      :tabindex="block ? 0 : undefined"
      :role="block ? 'group' : undefined"
      :aria-label="block ? props.label : undefined"
    ><code>{{ code }}</code></pre>
    <Button
      variant="ghost"
      size="sm"
      class="shrink-0"
      :aria-label="`${t('actions.copy')}: ${props.label}`"
      @click="copy(code)"
    >
      <Icon
        :name="copied ? 'lucide:check' : 'lucide:copy'"
        :class="copied ? 'text-success' : ''"
      />
      <span
        class="grid max-sm:sr-only"
        aria-live="polite"
      >
        <span
          v-for="label in labels"
          :key="label.text"
          class="col-start-1 row-start-1"
          :class="{ invisible: !label.shown }"
          :aria-hidden="!label.shown"
          >{{ label.text }}</span
        >
      </span>
    </Button>
  </div>
</template>
