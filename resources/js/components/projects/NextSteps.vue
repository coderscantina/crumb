<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import StatPanel from '~/components/stats/StatPanel.vue'
import { useProjectPublish } from '~/composables/useProjectPublish'
import { usePublishDialog } from '~/composables/usePublishDialog'
import { projectRoute } from '~/lib/project-routes'
import { useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * The way from a new project to a working banner: services, a first
 * publish, the tag on the site, a scan. It shows what is done and what is
 * next, and leaves once nothing is left. Only for people who can do the
 * steps: a client's person who approves has nothing to set up.
 */
const props = defineProps<{ project: App.Data.ProjectData }>()

const { t } = useI18n()
const { review } = usePublishDialog()
const { access, preview } = useProjectPublish(() => props.project)
const scans = useReactiveQuery('scans.overview', () => ({ projectId: props.project.id }))

/**
 * `done` is undefined while its query loads. The panel shows as soon as one
 * step is known to be open, so it does not arrive late and push the page.
 */
const steps = computed(() => {
  const installed = props.project.installCheck?.domains ?? []

  return [
    {
      key: 'services',
      done: preview.value && preview.value.config.services.length > 0,
      to: projectRoute(props.project.id, 'services'),
    },
    {
      key: 'publish',
      done: props.project.liveVersion !== null,
      // The review is a dialog, not a page.
      to: null,
    },
    {
      key: 'install',
      done: installed.length > 0 && installed.every((result) => result.status === 'found'),
      to: { hash: '#install' },
    },
    {
      key: 'scan',
      done: scans.data.value?.scans.some((scan) => scan.status === 'done'),
      to: projectRoute(props.project.id, 'scans'),
    },
  ] as const
})

const next = computed(() => steps.value.find((step) => step.done === false))
const done = computed(() => steps.value.filter((step) => step.done).length)
</script>

<template>
  <StatPanel
    v-if="next && access.canEdit.value"
    :title="t('projects.steps.title')"
    :meta="t('projects.steps.progress', { done, total: steps.length })"
    data-next-steps
  >
    <ol class="grid gap-1">
      <li
        v-for="step in steps"
        :key="step.key"
        class="-mx-2 flex items-start gap-3 rounded-control px-2 py-2"
        :class="step === next ? 'bg-fill' : ''"
        :data-step="step.key"
        :data-done="step.done === true"
      >
        <span
          class="mt-0.5 grid size-5 shrink-0 place-items-center rounded-full"
          :class="
            step.done
              ? 'bg-success/15 text-success'
              : 'shadow-[inset_0_0_0_1.5px_var(--color-border-strong)]'
          "
        >
          <Icon
            v-if="step.done"
            name="lucide:check"
            size="12"
          />
        </span>
        <span class="grid min-w-0 flex-1 gap-0.5">
          <span
            class="font-medium"
            :class="step.done ? 'text-muted' : 'text-primary'"
          >
            {{ t(`projects.steps.${step.key}.title`) }}
          </span>
          <span
            v-if="step === next"
            class="text-sm text-pretty text-muted"
          >
            {{ t(`projects.steps.${step.key}.text`) }}
          </span>
        </span>
        <template v-if="step === next">
          <button
            v-if="step.to === null"
            type="button"
            class="mt-0.5 shrink-0 cursor-pointer rounded-sm text-sm font-medium text-primary underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-default disabled:opacity-50"
            :disabled="!access.canPublish.value"
            @click="review"
          >
            {{ t(`projects.steps.${step.key}.action`) }}
          </button>
          <RouterLink
            v-else
            :to="step.to"
            class="mt-0.5 shrink-0 rounded-sm text-sm font-medium text-primary underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
          >
            {{ t(`projects.steps.${step.key}.action`) }}
          </RouterLink>
        </template>
      </li>
    </ol>
  </StatPanel>
</template>
