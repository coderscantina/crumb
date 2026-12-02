<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import BannerBeforeAfter from '~/components/projects/BannerBeforeAfter.vue'
import ChangeList from '~/components/projects/ChangeList.vue'
import CodeSnippet from '~/components/projects/CodeSnippet.vue'
import { Button } from '~/components/ui/button'
import { Checkbox } from '~/components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '~/components/ui/dialog'
import { Label } from '~/components/ui/label'
import { Skeleton } from '~/components/ui/skeleton'
import { Textarea } from '~/components/ui/textarea'
import { useFormat } from '~/composables/useFormat'
import { useProjectPublish } from '~/composables/useProjectPublish'
import { usePublishDialog } from '~/composables/usePublishDialog'
import { shippedDrafts } from '~/lib/locale-drafts'
import { projectRoute } from '~/lib/project-routes'
import { problemSection } from '~/lib/publish-problems'
import { useReactiveMutation, useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * The review before a publish, and what happened after it. It opens with
 * three answers: what blocks the publish, what it replaces, and whether
 * visitors are asked again, which the person can also decide themselves by
 * giving a reason. Then the live and the proposed banner side by
 * side, then what changes for visitors as sentences. A blocked publish
 * button says how many issues are left instead of fading. Languages that
 * ship texts or TCF labels an AI drafted and nobody checked are named as a
 * warning, never a blocker: they publish labelled unreviewed. Once sent it
 * stays open on the outcome: the version is live, or the request is with
 * the client.
 */
const props = defineProps<{ project: App.Data.ProjectData }>()
const open = defineModel<boolean>('open', { default: false })

const { t } = useI18n()
const { dateTime } = useFormat()
const {
  access,
  preview,
  problems,
  changes,
  needsApproval: noticed,
  skipsApproval: unnoticed,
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

const { askAgain } = usePublishDialog()
const reason = ref('')
/** Set by a confirm without a reason; writing one settles it. */
const tried = ref(false)
const reasonMissing = computed(() => tried.value && reason.value.trim() === '')

watch(open, (value) => {
  if (!value) return
  result.value = null
  // A new request replaces the waiting one, so what that one said about asking again carries over.
  reason.value = props.project.pending?.askAgainReason ?? ''
  if (reason.value) askAgain.value = true
  tried.value = false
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
/** The person can ask everyone again where the publish would not do it by itself. */
const canAskAgain = computed(
  () => !first.value && preview.value !== undefined && !preview.value.asksAgain
)
const askingAgain = computed(() => canAskAgain.value && askAgain.value)
/** Asking every visitor again is never unnoticed, so the client approves it. */
const needsApproval = computed(() => noticed.value || (unnoticed.value && askingAgain.value))
const skipsApproval = computed(() => unnoticed.value && !askingAgain.value)
const version = computed(() => preview.value?.nextVersion ?? 1)
const blocked = computed(() => problems.value.length > 0)

/** The banner this publish puts live, in its default language. */
const proposed = computed(() => {
  const config = preview.value?.config
  const texts = config && preview.value?.locales[config.locales.default]
  return config && texts ? { config, texts } : null
})

/** What the publish replaces: the live version, where it runs. */
const replaces = computed(() => {
  const live = t('projects.status.liveSince', {
    version: props.project.liveVersion,
    when: dateTime(props.project.publishedAt),
  })
  return props.project.domains.length > 0
    ? t('projects.review.decision.on', { live, domains: props.project.domains.join(', ') })
    : live
})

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

// Mounted with every project page: ask only once the review opens.
const sources = useReactiveQuery('projects.textSources', undefined, { enabled: open })
const services = useReactiveQuery('projects.services', () => ({ projectId: props.project.id }), {
  enabled: open,
})

/** How many languages a warning names before it says how many more. */
const NAMED = 4

const languageList = (codes: readonly string[]) => {
  const names = codes.map((code) => t(`projects.locales.${code}`))
  return names.length > NAMED
    ? t('projects.publish.drafts.more', {
        languages: names.slice(0, NAMED).join(', '),
        count: names.length - NAMED,
      })
    : names.join(', ')
}

/** The published languages that ship unchecked AI drafts, of the banner texts and the TCF labels. */
const drafts = computed(() => {
  const config = preview.value?.config
  const all = sources.data.value
  if (!config || !all) return []
  const byLocale = new Map(all.map((source) => [source.locale, source]))
  const codes = config.locales.available
  const texts = codes.filter(
    (code) =>
      shippedDrafts(
        byLocale.get(code),
        props.project.texts[code] ?? {},
        services.data.value?.services ?? []
      ).length > 0
  )
  const labels = config.tcf
    ? codes.filter((code) => (byLocale.get(code)?.tcfDrafts.length ?? 0) > 0)
    : []

  /** One line per kind, named after the section that shows them. */
  const line = (key: 'texts' | 'tcf', drafted: readonly string[]) =>
    drafted.length === 0
      ? []
      : [
          {
            key,
            text: t(`projects.publish.drafts.${key}`, {
              count: drafted.length,
              languages: languageList(drafted),
            }),
          },
        ]

  return [...line('texts', texts), ...line('tcf', labels)]
})

const snippet = computed(() => `<script src="${props.project.pointerUrl}"><` + `/script>`)

const confirm = () => {
  if (blocked.value || isLoading.value || publish.isPending.value || result.value) return
  const askAgainReason = askingAgain.value ? reason.value.trim() : null
  if (askAgainReason === '') {
    tried.value = true
    document.getElementById('ask-again-reason')?.focus()
    return
  }
  publish.mutate({ id: props.project.id, askAgainReason })
}

const scanNow = () => {
  scan.mutate({ projectId: props.project.id })
  open.value = false
}
</script>

<template>
  <Dialog v-model:open="open">
    <DialogContent
      :class="result === null ? 'max-w-3xl' : 'max-w-xl'"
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
          <Skeleton class="h-11 w-full" />
          <Skeleton class="h-11 w-full" />
          <Skeleton class="h-11 w-full" />
        </div>

        <template v-else>
          <dl
            class="grid border-y border-border text-list"
            data-review-decision
          >
            <div
              class="grid gap-x-6 gap-y-1 py-3 sm:grid-cols-[10rem_minmax(0,1fr)]"
              data-review-blocks
            >
              <dt class="text-muted">{{ t('projects.review.decision.blocks') }}</dt>
              <dd
                v-if="blocked"
                class="grid gap-1.5"
              >
                <p
                  v-for="problem in problems"
                  :key="problem"
                  class="flex items-start gap-2.5 text-primary"
                >
                  <Icon
                    name="lucide:triangle-alert"
                    class="mt-0.5 shrink-0 text-warning"
                    aria-hidden="true"
                  />
                  <span class="min-w-0 flex-1 text-pretty">{{ t(problem) }}</span>
                  <RouterLink
                    :to="projectRoute(project.id, problemSection(problem))"
                    :data-problem-link="problemSection(problem)"
                    class="shrink-0 rounded-sm font-medium underline underline-offset-4"
                    @click="open = false"
                  >
                    {{ t('projects.review.fix') }}
                  </RouterLink>
                </p>
              </dd>
              <dd
                v-else
                class="text-primary"
              >
                {{ t('projects.review.decision.nothing') }}
              </dd>
            </div>
            <div
              class="grid gap-x-6 gap-y-1 border-t border-border py-3 sm:grid-cols-[10rem_minmax(0,1fr)]"
            >
              <dt class="text-muted">{{ t('projects.review.decision.replaces') }}</dt>
              <dd class="text-pretty text-primary tabular-nums">
                {{ first ? t('projects.review.decision.replacesFirst') : replaces }}
              </dd>
            </div>
            <div
              class="grid gap-x-6 gap-y-1 border-t border-border py-3 sm:grid-cols-[10rem_minmax(0,1fr)]"
            >
              <dt class="text-muted">{{ t('projects.review.decision.asks') }}</dt>
              <dd
                class="grid gap-3 text-pretty text-primary"
                :data-review-asks="
                  first ? 'first' : preview?.asksAgain || askingAgain ? 'yes' : 'no'
                "
              >
                <p>
                  {{
                    first
                      ? t('projects.review.decision.asksFirst')
                      : preview?.asksAgain
                        ? t('projects.review.decision.asksYes')
                        : askingAgain
                          ? t('projects.review.askAgain.on')
                          : t('projects.review.decision.asksNo')
                  }}
                </p>
                <template v-if="canAskAgain">
                  <label class="flex items-center gap-2.5">
                    <Checkbox
                      v-model="askAgain"
                      data-ask-again
                    />
                    {{ t('projects.review.askAgain.label') }}
                  </label>
                  <div
                    v-if="askAgain"
                    class="grid gap-1.5"
                  >
                    <Label for="ask-again-reason">{{ t('projects.review.askAgain.reason') }}</Label>
                    <Textarea
                      id="ask-again-reason"
                      v-model="reason"
                      rows="2"
                      maxlength="1000"
                      aria-describedby="ask-again-hint"
                      :aria-invalid="reasonMissing"
                    />
                    <p
                      v-if="reasonMissing"
                      class="text-sm text-destructive"
                      role="alert"
                    >
                      {{ t('projects.review.askAgain.missing') }}
                    </p>
                    <p
                      id="ask-again-hint"
                      class="text-sm text-muted"
                    >
                      {{ t('projects.review.askAgain.hint') }}
                    </p>
                  </div>
                </template>
              </dd>
            </div>
          </dl>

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

          <ul
            v-if="drafts.length > 0"
            class="grid gap-2 rounded-control border border-warning/30 bg-warning/8 px-3 py-2.5"
            data-review-drafts
          >
            <li
              v-for="line in drafts"
              :key="line.key"
              class="flex flex-wrap items-start gap-x-2.5 gap-y-1 text-primary"
              :data-review-draft="line.key"
            >
              <Icon
                name="lucide:sparkles"
                class="mt-1 shrink-0 text-warning"
                aria-hidden="true"
              />
              <span class="min-w-0 flex-1 basis-60 text-pretty">{{ line.text }}</span>
              <RouterLink
                :to="projectRoute(project.id, line.key)"
                class="shrink-0 font-medium underline underline-offset-4"
                @click="open = false"
              >
                {{ t('projects.publish.drafts.open') }}
              </RouterLink>
            </li>
          </ul>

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

          <BannerBeforeAfter
            :live="preview?.live ?? null"
            :proposed="proposed"
            :live-version="first ? null : project.liveVersion"
            :next-version="version"
          />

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
            />
            <p
              v-else
              class="text-primary"
            >
              {{ t('projects.changes.none') }}
            </p>
          </section>
        </template>

        <!-- Held at the bottom while the review scrolls above it. -->
        <div
          class="sticky bottom-0 flex flex-wrap justify-end gap-2 border-t border-border bg-card pt-4"
        >
          <Button
            variant="ghost"
            @click="open = false"
          >
            {{ t('actions.cancel') }}
          </Button>
          <Button
            v-if="blocked"
            variant="default"
            class="disabled:opacity-100"
            disabled
            data-publish-blocked
          >
            {{ t('projects.review.blocked', { count: problems.length }) }}
          </Button>
          <Button
            v-else
            variant="accent"
            :loading="publish.isPending.value"
            :disabled="isLoading"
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
