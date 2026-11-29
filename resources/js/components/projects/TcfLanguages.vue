<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import StatPanel from '~/components/stats/StatPanel.vue'
import { useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * Who stands behind the TCF labels in each language of the project. The
 * purposes and their descriptions are IAB's own translations; crumb's labels
 * around them (locales/tcf) are the DE and EN source, waiting for a legal
 * review, or translations that may still be an AI draft nobody checked.
 */
const props = defineProps<{ locales: readonly string[] }>()

const { t } = useI18n()
const sources = useReactiveQuery('projects.textSources')

const STATES = ['drafts', 'source', 'checked'] as const
type State = (typeof STATES)[number]

const ICONS = {
  drafts: ['lucide:sparkles', 'text-warning'],
  source: ['lucide:scale', 'text-warning'],
  checked: ['lucide:check', 'text-success'],
} as const satisfies Record<State, readonly [string, string]>

const groups = computed(() => {
  const byLocale = new Map((sources.data.value ?? []).map((source) => [source.locale, source]))
  const state = (source: App.Data.LocaleSourceData): State | null => {
    if (source.tcfDrafts.length > 0) return 'drafts'
    if (source.locale === 'de' || source.locale === 'en') return source.reviewed ? null : 'source'
    return 'checked'
  }

  return STATES.map((key) => ({
    key,
    names: props.locales
      .filter((code) => {
        const source = byLocale.get(code)
        return source !== undefined && state(source) === key
      })
      .map((code) => t(`projects.locales.${code}`)),
  })).filter((group) => group.names.length > 0)
})
</script>

<template>
  <StatPanel
    :title="t('projects.tcf.languages.title')"
    data-tcf-languages
  >
    <div class="grid gap-3">
      <p class="text-sm text-pretty text-muted">{{ t('projects.tcf.languages.hint') }}</p>
      <ul class="grid gap-3">
        <li
          v-for="group in groups"
          :key="group.key"
          class="flex items-start gap-2.5"
          :data-tcf-language-state="group.key"
        >
          <Icon
            :name="ICONS[group.key][0]"
            class="mt-1 shrink-0"
            :class="ICONS[group.key][1]"
            aria-hidden="true"
          />
          <span class="grid min-w-0">
            <span class="font-medium text-primary">{{
              t(`projects.tcf.languages.${group.key}`, { count: group.names.length })
            }}</span>
            <span class="text-sm text-pretty text-muted">{{ group.names.join(', ') }}</span>
          </span>
        </li>
      </ul>
    </div>
  </StatPanel>
</template>
