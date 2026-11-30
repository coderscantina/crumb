<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import ChangeList from '~/components/projects/ChangeList.vue'
import { Button } from '~/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '~/components/ui/dialog'
import { Skeleton } from '~/components/ui/skeleton'
import { useFormat } from '~/composables/useFormat'
import { useProjectAccess } from '~/composables/useProjectAccess'
import { projectRoute } from '~/lib/project-routes'
import { problemSection } from '~/lib/publish-problems'
import { useReactiveMutation, useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * The promote review of a test environment (0026): what production's
 * visitors get, whether they are asked again, what blocks it, and what
 * production published since this environment was created or last promoted,
 * which the promote overwrites unless it was redone here. Production then
 * publishes, through the client's approval where the client asks for it.
 */
const props = defineProps<{ project: App.Data.ProjectData }>()
const open = defineModel<boolean>('open', { default: false })

const { t } = useI18n()
const format = useFormat()
const router = useRouter()
const access = useProjectAccess(() => props.project)

const review = useReactiveQuery('projects.promoteReview', () => ({ projectId: props.project.id }), {
  enabled: open,
})
const data = computed(() => review.data.value)
const blocked = computed(() => (data.value?.problems.length ?? 0) > 0)
/** Like any publish: a change visitors would notice waits for a client that approves. */
const waits = computed(
  () =>
    props.project.clientRights === 'approve' &&
    access.isAgency.value &&
    (data.value?.changes.length ?? 0) > 0
)

const promote = useReactiveMutation('projects.promote', {
  onSuccess: () => {
    open.value = false
    if (props.project.parentId) void router.push(projectRoute(props.project.parentId))
  },
})

const confirm = () => {
  if (blocked.value || !data.value || promote.isPending.value) return
  promote.mutate({ id: props.project.id })
}
</script>

<template>
  <Dialog v-model:open="open">
    <DialogContent
      class="max-w-xl"
      scroll-body
      submit-shortcut
      data-promote-review
      @submit="confirm"
    >
      <div class="grid gap-1 pr-8">
        <DialogTitle>
          {{ t('projects.promote.title', { environment: project.environment }) }}
        </DialogTitle>
        <DialogDescription>{{ t('projects.promote.description') }}</DialogDescription>
      </div>

      <div
        v-if="!data"
        class="grid gap-2"
        aria-busy="true"
      >
        <Skeleton class="h-6 w-3/4" />
        <Skeleton class="h-6 w-2/3" />
        <Skeleton class="h-6 w-1/2" />
      </div>

      <template v-else>
        <section class="grid gap-3">
          <h3 class="text-sm font-medium text-muted select-none">
            {{ t('projects.promote.changes') }}
          </h3>
          <ChangeList
            v-if="data.changes.length > 0"
            :changes="data.changes"
            class="max-h-72 overflow-y-auto"
          />
          <p
            v-else
            class="text-primary"
          >
            {{ t('projects.changes.none') }}
          </p>
        </section>

        <section
          v-if="data.productionPublishes.length > 0"
          class="grid gap-3 rounded-control border border-warning/30 bg-warning/8 px-3 py-2.5"
          data-promote-production
        >
          <p class="flex items-start gap-2.5 text-primary">
            <Icon
              name="lucide:git-merge"
              class="mt-1 shrink-0 text-warning"
              aria-hidden="true"
            />
            <span class="min-w-0 flex-1 text-pretty">
              {{
                t('projects.promote.meanwhile', {
                  count: data.productionPublishes.length,
                  date: format.date(data.since),
                })
              }}
            </span>
          </p>
          <ChangeList
            v-if="data.productionChanges.length > 0"
            :changes="data.productionChanges"
            class="max-h-48 overflow-y-auto"
          />
          <ul class="grid gap-1 text-sm text-muted">
            <li
              v-for="publish in data.productionPublishes"
              :key="publish.id"
            >
              {{
                t('projects.promote.publish', {
                  version: publish.configVersion ?? '',
                  date: format.dateTime(publish.publishedAt),
                  by: publish.requestedBy ?? t('projects.promote.system'),
                })
              }}
            </li>
          </ul>
        </section>

        <ul
          v-if="blocked"
          class="grid gap-2 rounded-control border border-warning/30 bg-warning/8 px-3 py-2.5"
        >
          <li
            v-for="problem in data.problems"
            :key="problem"
            class="flex items-start gap-2.5 text-primary"
          >
            <Icon
              name="lucide:triangle-alert"
              class="mt-1 shrink-0 text-warning"
              aria-hidden="true"
            />
            <span class="min-w-0 flex-1">{{ t(problem) }}</span>
            <RouterLink
              :to="projectRoute(project.id, problemSection(problem))"
              class="shrink-0 font-medium underline underline-offset-4"
              @click="open = false"
            >
              {{ t('projects.review.fix') }}
            </RouterLink>
          </li>
        </ul>
        <p
          v-else-if="data.asksAgain"
          class="flex items-start gap-2.5 rounded-control border border-warning/30 bg-warning/8 px-3 py-2.5 text-primary"
        >
          <Icon
            name="lucide:message-circle-question"
            class="mt-1 shrink-0 text-warning"
            aria-hidden="true"
          />
          {{ t('projects.review.asksAgain') }}
        </p>
        <p
          v-else
          class="flex items-start gap-2.5 text-muted"
        >
          <Icon
            name="lucide:check"
            class="mt-1 shrink-0"
            aria-hidden="true"
          />
          {{ t('projects.publish.keepsChoices') }}
        </p>
      </template>

      <div class="flex flex-wrap justify-end gap-2">
        <Button
          variant="ghost"
          @click="open = false"
        >
          {{ t('actions.cancel') }}
        </Button>
        <Button
          variant="accent"
          :loading="promote.isPending.value"
          :disabled="blocked || !data || data.unchanged"
          data-promote-confirm
          @click="confirm"
        >
          <Icon :name="waits ? 'lucide:send' : 'lucide:arrow-up-from-line'" />
          {{
            waits
              ? t('projects.promote.request', { client: project.clientName })
              : t('projects.promote.action')
          }}
        </Button>
      </div>
    </DialogContent>
  </Dialog>
</template>
