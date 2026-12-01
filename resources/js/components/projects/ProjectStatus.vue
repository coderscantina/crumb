<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import ChangeList from '~/components/projects/ChangeList.vue'
import DeclineDialog from '~/components/projects/DeclineDialog.vue'
import PreviewPanel from '~/components/projects/PreviewPanel.vue'
import { Button } from '~/components/ui/button'
import { Skeleton } from '~/components/ui/skeleton'
import { useFormat } from '~/composables/useFormat'
import { useProjectPublish } from '~/composables/useProjectPublish'
import { usePublishDialog } from '~/composables/usePublishDialog'
import { projectRoute } from '~/lib/project-routes'
import { problemSection } from '~/lib/publish-problems'
import { useReactiveMutation } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * Where the banner stands and what waits: live, never published, changes
 * that are not live with what they do to visitors, or a publish with the
 * client. The client's people approve or decline here, below what they are
 * asked to approve: the request's own changes and its banner as it was sent,
 * never the draft that may have moved on since. Approve names the request
 * shown, so a newer request cannot be approved unseen.
 */
const props = defineProps<{ project: App.Data.ProjectData }>()

const { t } = useI18n()
const { dateTime } = useFormat()
const { review } = usePublishDialog()
const { access, preview, state, problems, changes, hasChanges, isLoading, isError, refetch } =
  useProjectPublish(() => props.project)

const approve = useReactiveMutation('projects.approve')
const declining = ref(false)

const pending = computed(() => props.project.pending)
const nextVersion = computed(() => (props.project.liveVersion ?? 0) + 1)
/** A publish waits and this person is the one to decide it. */
const deciding = computed(() => props.project.pending !== null && access.canApprove.value)
const requester = computed(() => pending.value?.requestedBy ?? t('projects.publish.someone'))
/** The preview of the waiting request, once the preview describes the same request as the project. */
const requested = computed(() =>
  preview.value && pending.value && preview.value.pendingId === pending.value.id
    ? preview.value
    : null
)
const requestedLocale = ref<string>()
const requestedTexts = computed(() => {
  const config = requested.value?.pendingConfig
  const locales = requested.value?.pendingLocales
  if (!config || !locales) return null
  return locales[requestedLocale.value ?? config.locales.default] ?? null
})

const head = computed(() => {
  const live =
    props.project.liveVersion === null
      ? null
      : t('projects.status.liveSince', {
          version: props.project.liveVersion,
          when: dateTime(props.project.publishedAt),
        })

  switch (state.value) {
    case 'draft':
      return {
        icon: 'lucide:circle-dashed',
        tone: 'text-muted',
        title: t('projects.status.draft.title'),
        text: t('projects.status.draft.text'),
      }
    case 'pending':
      return {
        icon: 'lucide:hourglass',
        tone: 'text-warning',
        title: access.canApprove.value
          ? t('projects.status.approve.title', {
              name: requester.value,
              version: nextVersion.value,
            })
          : t('projects.status.pending.title', { client: props.project.clientName }),
        text: access.canApprove.value
          ? t('projects.status.approve.text')
          : t('projects.status.pending.text', {
              name: requester.value,
              when: dateTime(pending.value?.createdAt),
            }),
      }
    case 'changed':
      return {
        icon: 'lucide:circle-dot',
        tone: 'text-accent',
        title: t('projects.status.changed.title', {
          count: Math.max(changes.value.length, 1),
        }),
        text: live ?? '',
      }
    default:
      return {
        icon: 'lucide:check',
        tone: 'text-success',
        title: t('projects.status.live.title'),
        text: live ?? '',
      }
  }
})

/**
 * What the list under the head shows: the request with the client, or the
 * unpublished changes. The person who approves sees all of it.
 */
const listed = computed(() =>
  state.value === 'pending' ? (requested.value?.pendingChanges ?? []) : changes.value
)
</script>

<template>
  <section
    class="grid gap-5 rounded-panel border border-panel-border bg-panel p-5"
    :data-publish-state="state"
  >
    <div class="flex flex-wrap items-start justify-between gap-x-6 gap-y-4">
      <div class="flex min-w-0 flex-1 basis-72 items-start gap-3">
        <span
          class="mt-0.5 grid size-8 shrink-0 place-items-center rounded-full bg-fill"
          :class="head.tone"
        >
          <Icon :name="head.icon" />
        </span>
        <div class="grid min-w-0 gap-0.5">
          <h2 class="text-lg font-semibold text-pretty text-primary">{{ head.title }}</h2>
          <p class="text-pretty text-muted tabular-nums">{{ head.text }}</p>
        </div>
      </div>

      <Button
        v-if="!deciding && access.canPublish.value && (state === 'draft' || hasChanges)"
        variant="accent"
        @click="review"
      >
        <Icon name="lucide:upload" />
        {{
          state === 'pending' ? t('projects.status.pending.again') : t('projects.publish.review')
        }}
      </Button>
    </div>

    <div
      v-if="isLoading && state !== 'draft'"
      class="grid gap-2 border-t border-border pt-4"
      aria-busy="true"
    >
      <Skeleton class="h-5 w-2/3" />
      <Skeleton class="h-5 w-1/2" />
    </div>

    <p
      v-else-if="isError && !preview"
      class="flex flex-wrap items-center gap-x-3 gap-y-1 border-t border-border pt-4 text-muted"
    >
      {{ t('projects.status.loadError') }}
      <Button
        variant="default"
        size="sm"
        @click="refetch()"
      >
        {{ t('errorBoundary.retry') }}
      </Button>
    </p>

    <template v-else>
      <div
        v-if="preview && state !== 'live' && state !== 'draft'"
        class="grid gap-3 border-t border-border pt-4"
      >
        <h3 class="text-sm font-medium text-muted select-none">
          {{ t('projects.changes.title') }}
        </h3>
        <ChangeList
          v-if="listed.length > 0"
          :changes="listed"
          :limit="deciding ? undefined : 6"
        />
        <p
          v-else
          class="text-primary"
        >
          {{
            project.liveVersion === null
              ? t('projects.review.firstDescription')
              : t('projects.changes.none')
          }}
        </p>
        <p
          v-if="
            project.liveVersion !== null &&
            (state === 'pending' ? preview.pendingAsksAgain : preview.asksAgain)
          "
          class="text-sm text-muted"
        >
          {{ t('projects.review.asksAgain') }}
        </p>
      </div>

      <p
        v-if="state === 'pending' && hasChanges && access.isAgency.value"
        class="flex items-start gap-2.5 border-t border-border pt-4 text-muted"
      >
        <Icon
          name="lucide:info"
          class="mt-1 shrink-0"
          aria-hidden="true"
        />
        {{ t('projects.status.pending.movedOn') }}
      </p>

      <ul
        v-if="access.canPublish.value && problems.length > 0 && state !== 'live'"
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
          >
            {{ t('projects.review.fix') }}
          </RouterLink>
        </li>
      </ul>
    </template>

    <template v-if="deciding && pending">
      <div
        v-if="requested?.pendingConfig"
        class="grid gap-3 border-t border-border pt-4"
        data-requested-banner
      >
        <h3 class="text-sm font-medium text-muted select-none">
          {{ t('projects.status.approve.preview') }}
        </h3>
        <PreviewPanel
          v-model:locale="requestedLocale"
          :config="requested.pendingConfig"
          :texts="requestedTexts"
          :locales="requested.pendingConfig.locales.available"
        />
      </div>
      <div class="flex flex-wrap justify-end gap-2 border-t border-border pt-4">
        <Button
          variant="ghost"
          @click="declining = true"
        >
          {{ t('projects.publish.reject') }}
        </Button>
        <Button
          variant="accent"
          :loading="approve.isPending.value"
          :disabled="!requested?.pendingId"
          @click="requested?.pendingId && approve.mutate({ id: requested.pendingId })"
        >
          <Icon name="lucide:check" />
          {{ t('projects.publish.approve') }}
        </Button>
      </div>
      <DeclineDialog
        v-model:open="declining"
        :publication-id="pending.id"
      />
    </template>
  </section>
</template>
