<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import ChangeList from '~/components/projects/ChangeList.vue'
import CodeSnippet from '~/components/projects/CodeSnippet.vue'
import { Button } from '~/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '~/components/ui/dialog'
import { Skeleton } from '~/components/ui/skeleton'
import { useProjectPublish } from '~/composables/useProjectPublish'
import { projectRoute } from '~/lib/project-routes'
import { problemSection } from '~/lib/publish-problems'
import { useReactiveMutation } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * The review before a publish, and what happened after it. It lists what
 * changes for visitors, says whether they are asked again and what still
 * blocks the publish. Once sent it stays open on the outcome: the version
 * is live, or the request is with the client.
 */
const props = defineProps<{ project: App.Data.ProjectData }>()
const open = defineModel<boolean>('open', { default: false })

const { t } = useI18n()
const {
  access,
  preview,
  problems,
  changes,
  needsApproval,
  skipsApproval,
  nothingToConsent,
  isLoading,
} = useProjectPublish(() => props.project)

const result = ref<App.Data.PublicationData | null>(null)
const publish = useReactiveMutation('projects.publish', {
  onSuccess: (publication) => {
    result.value = publication
  },
})
const scan = useReactiveMutation('scans.request')

watch(open, (value) => {
  if (value) result.value = null
})

// Held while the dialog is open: the publish itself makes the project live.
const first = ref(false)
watch(
  open,
  (value) => {
    if (value) first.value = props.project.liveVersion === null
  },
  { immediate: true }
)
const version = computed(() => preview.value?.nextVersion ?? 1)
const blocked = computed(() => problems.value.length > 0)

/** A first publish has no version to compare with: say what it puts live. */
const summary = computed(() => {
  const config = preview.value?.config
  if (!config) return []
  return [
    {
      icon: 'lucide:blocks',
      text: t('projects.review.first.services', {
        count: config.services.length,
        categories: config.categories.length,
      }),
    },
    {
      icon: 'lucide:languages',
      text: t('projects.review.first.languages', {
        count: config.locales.available.length,
        languages: config.locales.available.map((code) => t(`projects.locales.${code}`)).join(', '),
      }),
    },
    {
      icon: 'lucide:scale',
      text: t(`projects.review.first.policy.${config.policy.default}`),
    },
  ]
})

const snippet = computed(() => `<script src="${props.project.pointerUrl}"><` + `/script>`)

const confirm = () => {
  if (blocked.value || isLoading.value || publish.isPending.value || result.value) return
  publish.mutate({ id: props.project.id })
}

const scanNow = () => {
  scan.mutate({ projectId: props.project.id })
  open.value = false
}
</script>

<template>
  <Dialog v-model:open="open">
    <DialogContent
      class="max-w-xl"
      submit-shortcut
      @submit="confirm"
    >
      <template v-if="result === null">
        <div class="grid gap-1 pr-8">
          <DialogTitle>
            {{
              needsApproval
                ? t('projects.review.requestTitle', { version, client: project.clientName })
                : t('projects.review.title', { version })
            }}
          </DialogTitle>
          <DialogDescription>
            {{
              first
                ? t('projects.review.firstDescription')
                : t('projects.review.description', { version: project.liveVersion })
            }}
          </DialogDescription>
        </div>

        <div
          v-if="isLoading"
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
              {{ first ? t('projects.review.first.title') : t('projects.changes.title') }}
            </h3>
            <ul
              v-if="first"
              class="grid gap-2"
            >
              <li
                v-for="line in summary"
                :key="line.icon"
                class="flex items-start gap-2.5 text-primary"
              >
                <Icon
                  :name="line.icon"
                  class="mt-1 shrink-0 text-muted"
                  aria-hidden="true"
                />
                {{ line.text }}
              </li>
            </ul>
            <ChangeList
              v-else-if="changes.length > 0"
              :changes="changes"
              class="max-h-72 overflow-y-auto"
            />
            <p
              v-else
              class="text-primary"
            >
              {{ t('projects.changes.none') }}
            </p>
          </section>

          <p
            v-if="first && nothingToConsent && !blocked"
            class="flex flex-wrap items-start gap-x-2.5 gap-y-1 rounded-control border border-warning/30 bg-warning/8 px-3 py-2.5 text-primary"
            data-review-no-services
          >
            <Icon
              name="lucide:triangle-alert"
              class="mt-1 shrink-0 text-warning"
              aria-hidden="true"
            />
            <span class="min-w-0 flex-1 basis-60">{{ t('projects.review.noServices') }}</span>
            <RouterLink
              :to="projectRoute(project.id, 'services')"
              class="shrink-0 font-medium underline underline-offset-4"
              @click="open = false"
            >
              {{ t('projects.review.addServices') }}
            </RouterLink>
          </p>

          <p
            v-if="skipsApproval"
            class="flex items-start gap-2.5 text-muted"
            data-review-skips-approval
          >
            <Icon
              name="lucide:info"
              class="mt-1 shrink-0"
              aria-hidden="true"
            />
            {{ t('projects.review.noApproval', { client: project.clientName }) }}
          </p>

          <ul
            v-if="blocked"
            class="grid gap-2 rounded-control border border-warning/30 bg-warning/8 px-3 py-2.5"
          >
            <li
              v-for="problem in problems"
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
                :data-problem-link="problemSection(problem)"
                class="shrink-0 font-medium underline underline-offset-4"
                @click="open = false"
              >
                {{ t('projects.review.fix') }}
              </RouterLink>
            </li>
          </ul>

          <p
            v-else-if="preview?.asksAgain && !first"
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
            v-else-if="!first"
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
            :loading="publish.isPending.value"
            :disabled="blocked || isLoading"
            @click="confirm"
          >
            <Icon :name="needsApproval ? 'lucide:send' : 'lucide:upload'" />
            {{
              needsApproval
                ? t('projects.publish.request')
                : t('projects.publish.action', { version })
            }}
          </Button>
        </div>
      </template>

      <div
        v-else
        class="grid gap-5"
        data-publish-result
      >
        <div class="grid justify-items-start gap-3 pr-8">
          <span
            class="grid size-10 place-items-center rounded-full motion-safe:animate-in motion-safe:duration-300 motion-safe:zoom-in-75"
            :class="
              result.status === 'published' ? 'bg-success/15 text-success' : 'bg-fill text-primary'
            "
          >
            <Icon
              :name="result.status === 'published' ? 'lucide:check' : 'lucide:send'"
              size="20"
            />
          </span>
          <div class="grid gap-1">
            <DialogTitle>
              {{
                result.status === 'published'
                  ? t('projects.review.done.title', { version: result.configVersion })
                  : t('projects.review.sent.title', { client: project.clientName })
              }}
            </DialogTitle>
            <DialogDescription>
              {{
                result.status === 'published'
                  ? first
                    ? t('projects.review.done.first')
                    : t('projects.review.done.description')
                  : t('projects.review.sent.description')
              }}
            </DialogDescription>
          </div>
        </div>

        <CodeSnippet
          v-if="result.status === 'published' && first"
          :code="snippet"
          :label="t('projects.install.tag')"
        />

        <div class="flex flex-wrap justify-end gap-2">
          <Button
            v-if="
              result.status === 'published' && access.canEdit.value && project.domains.length > 0
            "
            variant="default"
            :loading="scan.isPending.value"
            @click="scanNow"
          >
            <Icon name="lucide:scan-search" />
            {{ t('projects.review.done.scan') }}
          </Button>
          <Button
            variant="primary"
            @click="open = false"
          >
            {{ t('projects.review.done.close') }}
          </Button>
        </div>
      </div>
    </DialogContent>
  </Dialog>
</template>
