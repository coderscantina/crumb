<script setup lang="ts">
import { toast } from 'vue-sonner'

import Icon from '~/components/Icon.vue'
import { Button } from '~/components/ui/button'
import { useI18n } from '~/plugins/i18n'

/**
 * The element an agency puts into the client's privacy policy page: the
 * banner fills it with the project's categories, services and cookies, the
 * visitor's consent ID and a button for the settings.
 */
const { t } = useI18n()

const snippet = '<div data-crumb-cookies></div>'

const copy = async () => {
  await navigator.clipboard.writeText(snippet)
  toast.success(t('projects.embed.copied'))
}
</script>

<template>
  <section class="grid content-start gap-2">
    <div class="flex items-center justify-between gap-2">
      <h3 class="text-sm font-medium text-primary">{{ t('projects.cookieEmbed.title') }}</h3>
      <Button
        variant="ghost"
        size="sm"
        @click="copy"
      >
        <Icon name="lucide:copy" />
        {{ t('actions.copy') }}
      </Button>
    </div>
    <pre
      class="rounded-control bg-input px-3 py-2.5 font-mono text-sm break-all whitespace-pre-wrap text-primary select-text"
    ><code>{{ snippet }}</code></pre>
    <p class="text-sm text-muted">{{ t('projects.cookieEmbed.hint') }}</p>
  </section>
</template>
