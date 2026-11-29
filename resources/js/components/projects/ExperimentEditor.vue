<script setup lang="ts">
import ExperimentResults from '~/components/consent/ExperimentResults.vue'
import ExperimentForm from '~/components/projects/ExperimentForm.vue'
import ExperimentTrail from '~/components/projects/ExperimentTrail.vue'
import { Alert } from '~/components/ui/alert'
import { Badge } from '~/components/ui/badge'
import { Button } from '~/components/ui/button'
import { Skeleton } from '~/components/ui/skeleton'
import { useAuth } from '~/composables/useAuth'
import { useConfirm } from '~/composables/useConfirm'
import { useProjectAccess } from '~/composables/useProjectAccess'
import { hasAbilityRequirement } from '~/lib/access-control'
import { useReactiveMutation, useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * A project's banner experiment (decision 0024): variant b against the
 * main banner, its start, stop and apply with who did them, and its
 * results, earlier experiments' included. Everything here
 * reaches visitors with the next publish, like any other banner change.
 */
const props = defineProps<{ project: App.Data.ProjectData }>()

const { t } = useI18n()
const { confirm } = useConfirm()
const auth = useAuth()
const access = useProjectAccess(() => props.project)

const state = useReactiveQuery('experiments.show', () => ({ projectId: props.project.id }))
const experiment = computed(() => state.data.value?.experiment ?? null)
const creating = ref(false)
const editing = computed(
  () => access.canEdit.value && (creating.value || experiment.value?.status === 'draft')
)
const ended = computed(
  () => experiment.value === null || ['stopped', 'applied'].includes(experiment.value.status)
)
/** Results render once any experiment started, so earlier ones stay visible next to a new draft. */
const showsResults = computed(() => hasAbilityRequirement(auth.me.value, 'consent.view'))

const start = useReactiveMutation('experiments.start')
const stop = useReactiveMutation('experiments.stop')
const apply = useReactiveMutation('experiments.apply')

const act = async (
  mutation: typeof start | typeof stop | typeof apply,
  name: 'start' | 'stop' | 'apply'
) => {
  const current = experiment.value
  if (!current) return
  const draft = current.status === 'draft'
  if (
    await confirm({
      title: t(name === 'stop' && draft ? 'experiments.discard' : `experiments.${name}Title`),
      message: t(`experiments.${name}Confirm`),
      confirmLabel: t(name === 'stop' && draft ? 'experiments.discard' : `experiments.${name}`),
      variant: name === 'stop' ? 'destructive' : 'primary',
    })
  ) {
    mutation.mutate({ id: current.id })
  }
}
</script>

<template>
  <div class="grid gap-6">
    <section class="grid max-w-3xl gap-3">
      <p class="text-sm text-primary">{{ t('experiments.intro') }}</p>
      <Alert
        color="info"
        icon="lucide:scale"
      >
        <p class="text-sm">{{ t('experiments.honesty') }}</p>
      </Alert>
      <p class="text-sm text-muted">{{ t('experiments.publishNote') }}</p>
    </section>

    <Skeleton
      v-if="!state.data.value"
      class="h-24 rounded-panel"
    />

    <template v-else>
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
          <h3 class="text-sm font-medium text-primary">{{ t('experiments.title') }}</h3>
          <Badge
            v-if="experiment && !creating"
            :variant="experiment.status === 'running' ? 'success' : 'surface'"
            size="sm"
          >
            {{ t(`experiments.status.${experiment.status}`) }}
          </Badge>
          <span
            v-if="experiment && !creating && experiment.status !== 'draft'"
            class="text-sm text-muted"
          >
            {{ t('experiments.splitSummary', { split: experiment.split }) }}
          </span>
          <span
            v-else-if="!experiment && !creating"
            class="text-sm text-muted"
          >
            {{ t('experiments.none') }}
          </span>
        </div>

        <div
          v-if="access.canEdit.value"
          class="flex flex-wrap gap-2"
        >
          <Button
            v-if="ended && !creating"
            variant="primary"
            @click="creating = true"
          >
            {{ t('experiments.new') }}
          </Button>
          <Button
            v-if="creating"
            variant="ghost"
            @click="creating = false"
          >
            {{ t('actions.cancel') }}
          </Button>
          <template v-if="experiment && !creating">
            <Button
              v-if="experiment.status === 'draft' || experiment.status === 'running'"
              variant="ghost"
              :loading="stop.isPending.value"
              @click="act(stop, 'stop')"
            >
              {{ experiment.status === 'draft' ? t('experiments.discard') : t('experiments.stop') }}
            </Button>
            <Button
              v-if="experiment.status === 'running' || experiment.status === 'stopped'"
              variant="outline"
              :loading="apply.isPending.value"
              @click="act(apply, 'apply')"
            >
              {{ t('experiments.apply') }}
            </Button>
            <Button
              v-if="experiment.status === 'draft'"
              variant="accent"
              :loading="start.isPending.value"
              @click="act(start, 'start')"
            >
              {{ t('experiments.start') }}
            </Button>
          </template>
        </div>
      </div>

      <ExperimentTrail
        v-if="experiment && !creating"
        :trail="experiment.trail"
      />

      <ExperimentForm
        v-if="editing"
        :key="creating ? 'new' : experiment?.id"
        :project="project"
        :experiment="creating ? null : experiment"
        @saved="creating = false"
      />

      <ExperimentResults
        v-if="showsResults && !creating"
        :project-id="project.id"
      />
    </template>
  </div>
</template>
