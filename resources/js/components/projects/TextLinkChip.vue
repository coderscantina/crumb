<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import { useI18n } from '~/plugins/i18n'

/**
 * Where a `{privacyPolicy}` or `{imprint}` placeholder in a banner text
 * points: the link's own text and the address, or that none is set yet.
 */
const props = defineProps<{
  label: string
  url: string | null
}>()

const { t } = useI18n()

/** The address without its scheme, as people read it. */
const target = computed(() => props.url?.replace(/^https?:\/\//, '').replace(/\/$/, '') ?? null)
</script>

<template>
  <span
    class="inline-flex max-w-full min-w-0 items-center gap-1 rounded-[5px] bg-fill px-1.5 align-baseline text-sm leading-6 font-medium whitespace-nowrap text-primary"
    :title="url ?? undefined"
    data-text-link
  >
    <Icon
      :name="url ? 'lucide:link' : 'lucide:link-2-off'"
      size="12"
      class="shrink-0"
      :class="url ? 'text-muted' : 'text-warning'"
      aria-hidden="true"
    />
    {{ label }}
    <span class="min-w-0 truncate font-normal text-muted"
      >· {{ target ?? t('projects.texts.linkUnset') }}</span
    >
  </span>
</template>
