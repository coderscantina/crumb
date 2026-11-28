<script setup lang="ts">
import { toast } from 'vue-sonner'

import { api } from '~/api'
import Icon from '~/components/Icon.vue'
import { Button } from '~/components/ui/button'
import { useFormat } from '~/composables/useFormat'
import { toastError } from '~/lib/toast-error'
import { useI18n } from '~/plugins/i18n'

/**
 * The tag a site puts first in its <head>, the markup for what it blocks,
 * and the install check that fetches each domain and looks for the tag.
 */
const props = defineProps<{ project: App.Data.ProjectData }>()

const { t } = useI18n()
// Written in two parts, or the SFC parser takes it for the end of this block.
const END = '<' + '/script>'
const { relative } = useFormat()

const snippet = computed(() => `<script src="${props.project.pointerUrl}">${END}`)
const blocked = computed(
  () =>
    `<script type="text/plain" data-crumb="google-analytics" src="https://www.googletagmanager.com/gtag/js?id=G-XXXX">${END}\n<iframe data-crumb="youtube" data-src="https://www.youtube-nocookie.com/embed/VIDEO"></iframe>`
)

const checking = ref(false)

const copy = async (text: string) => {
  await navigator.clipboard.writeText(text)
  toast.success(t('projects.embed.copied'))
}

const check = async () => {
  checking.value = true
  try {
    await api.projects.checkInstall(props.project.id)
  } catch (error) {
    toastError(t, 'projects.embed.checkFailed', error)
  } finally {
    checking.value = false
  }
}

const statusIcon: Record<string, string> = {
  found: 'lucide:circle-check',
  missing: 'lucide:circle-x',
  unreachable: 'lucide:circle-help',
}
</script>

<template>
  <section class="grid content-start gap-4">
    <div class="grid gap-2">
      <div class="flex items-center justify-between gap-2">
        <h3 class="text-sm font-medium text-primary">{{ t('projects.embed.title') }}</h3>
        <Button
          variant="ghost"
          size="sm"
          @click="copy(snippet)"
        >
          <Icon name="lucide:copy" />
          {{ t('actions.copy') }}
        </Button>
      </div>
      <pre
        class="rounded-control bg-input px-3 py-2.5 font-mono text-sm break-all whitespace-pre-wrap text-primary select-text"
      ><code>{{ snippet }}</code></pre>
      <p class="text-sm text-muted">{{ t('projects.embed.hint') }}</p>
    </div>

    <details class="group rounded-control border border-border px-3 py-2">
      <summary class="cursor-pointer text-sm font-medium text-primary select-none">
        {{ t('projects.embed.markup') }}
      </summary>
      <pre
        class="mt-2 overflow-x-auto font-mono text-xs text-muted select-text"
      ><code>{{ blocked }}</code></pre>
    </details>

    <div class="grid gap-2">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-sm font-medium text-primary">{{ t('projects.embed.checkTitle') }}</h3>
        <Button
          variant="default"
          size="sm"
          :loading="checking"
          :disabled="project.domains.length === 0"
          @click="check"
        >
          {{ t('projects.embed.check') }}
        </Button>
      </div>
      <p
        v-if="project.domains.length === 0"
        class="text-sm text-muted"
      >
        {{ t('projects.embed.noDomains') }}
      </p>
      <ul
        v-else-if="project.installCheck"
        class="grid gap-1.5"
      >
        <li
          v-for="result in project.installCheck.domains"
          :key="result.domain"
          class="flex items-center gap-2 text-sm"
        >
          <Icon
            :name="statusIcon[result.status] ?? 'lucide:circle'"
            :class="result.status === 'found' ? 'text-success' : 'text-warning'"
          />
          <span class="font-mono text-primary">{{ result.domain }}</span>
          <span class="text-muted">{{ t(`projects.embed.status.${result.status}`) }}</span>
        </li>
        <li class="text-xs text-muted">
          {{ t('projects.embed.checked', { when: relative(project.installCheck.checkedAt) }) }}
        </li>
      </ul>
    </div>
  </section>
</template>
