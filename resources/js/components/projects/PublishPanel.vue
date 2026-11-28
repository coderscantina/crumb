<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import { Button } from '~/components/ui/button'
import { useFormat } from '~/composables/useFormat'
import { useProjectAccess } from '~/composables/useProjectAccess'
import { useReactiveMutation, useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * Publish, or approve what the agency asked to publish. Says what a publish
 * would do before it is pressed: what blocks it, and whether visitors who
 * already chose are asked again.
 */
const props = defineProps<{ project: App.Data.ProjectData }>()

const { t } = useI18n()
const { dateTime } = useFormat()
const access = useProjectAccess(() => props.project)

const preview = useReactiveQuery('projects.preview', () => ({ projectId: props.project.id }))
const publish = useReactiveMutation('projects.publish')
const approve = useReactiveMutation('projects.approve')
const reject = useReactiveMutation('projects.reject')

const problems = computed(() => preview.data.value?.problems ?? [])
const waitsForClient = computed(
  () => props.project.clientRights === 'approve' && access.isAgency.value
)
</script>

<template>
  <section class="grid gap-4 rounded-panel border border-panel-border bg-panel p-5">
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div class="grid gap-1">
        <p class="text-sm text-muted">{{ t('projects.publish.live') }}</p>
        <p
          v-if="project.liveVersion !== null"
          class="text-lg font-semibold text-primary tabular-nums"
        >
          {{ t('projects.state.live', { version: project.liveVersion }) }}
          <span class="text-sm font-normal text-muted">
            · {{ dateTime(project.publishedAt) }}
          </span>
        </p>
        <p
          v-else
          class="text-lg font-semibold text-primary"
        >
          {{ t('projects.state.draft') }}
        </p>
      </div>

      <div
        v-if="access.canPublish.value"
        class="grid justify-items-end gap-1.5"
      >
        <Button
          variant="accent"
          :loading="publish.isPending.value"
          :disabled="problems.length > 0"
          @click="publish.mutate({ id: project.id })"
        >
          <Icon name="lucide:upload" />
          {{
            waitsForClient
              ? t('projects.publish.request')
              : t('projects.publish.action', { version: preview.data.value?.nextVersion ?? 1 })
          }}
        </Button>
        <p
          v-if="preview.data.value && problems.length === 0"
          class="text-sm text-muted"
        >
          {{
            preview.data.value.asksAgain
              ? t('projects.publish.asksAgain')
              : t('projects.publish.keepsChoices')
          }}
        </p>
      </div>
    </div>

    <ul
      v-if="access.canPublish.value && problems.length > 0"
      class="grid gap-1.5 rounded-control border border-warning/30 bg-warning/8 px-3 py-2.5 text-sm text-primary"
    >
      <li
        v-for="problem in problems"
        :key="problem"
        class="flex items-start gap-2"
      >
        <Icon
          name="lucide:triangle-alert"
          class="mt-0.5 shrink-0 text-warning"
        />
        {{ t(problem) }}
      </li>
    </ul>

    <div
      v-if="project.pending"
      class="flex flex-wrap items-center justify-between gap-3 rounded-control border border-warning/30 bg-warning/8 px-3 py-2.5"
    >
      <p class="text-sm text-primary">
        {{
          t('projects.publish.pending', {
            name: project.pending.requestedBy ?? t('projects.publish.someone'),
            when: dateTime(project.pending.createdAt),
          })
        }}
      </p>
      <div
        v-if="access.canApprove.value"
        class="flex gap-2"
      >
        <Button
          variant="ghost"
          :loading="reject.isPending.value"
          @click="reject.mutate({ id: project.pending.id })"
        >
          {{ t('projects.publish.reject') }}
        </Button>
        <Button
          variant="primary"
          :loading="approve.isPending.value"
          @click="approve.mutate({ id: project.pending.id })"
        >
          {{ t('projects.publish.approve') }}
        </Button>
      </div>
    </div>
  </section>
</template>
