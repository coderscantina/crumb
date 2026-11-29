<script setup lang="ts">
import { toast } from 'vue-sonner'

import { api } from '~/api'
import Icon from '~/components/Icon.vue'
import { Button } from '~/components/ui/button'
import { useScope } from '~/composables/useScope'
import { onboardingProgress, type OnboardingStep } from '~/lib/onboarding'
import { projectRoute } from '~/lib/project-routes'
import { toastError } from '~/lib/toast-error'
import { useI18n } from '~/plugins/i18n'

/**
 * The guided start on the dashboard of a team that has no recorded choice
 * yet: add a client, create a project, publish, put the snippet on the site,
 * and see the first choice arrive. Each step ticks itself off from what the
 * team holds, the open one says what to do and carries its one action.
 */
const props = defineProps<{ status: App.Data.OnboardingData }>()
const emit = defineEmits<{ dismiss: [] }>()

const { t } = useI18n()
const scope = useScope()

const progress = computed(() => onboardingProgress(props.status))

// Written in two parts, or the SFC parser takes it for the end of this block.
const END = '<' + '/script>'
const snippet = computed(() =>
  props.status.pointerUrl ? `<script src="${props.status.pointerUrl}">${END}` : ''
)

const copy = async () => {
  await navigator.clipboard.writeText(snippet.value)
  toast.success(t('onboarding.snippet.copied'))
}

const checking = ref(false)
/** What the last check found, per domain, until the step ticks itself off. */
const missing = ref<string[] | null>(null)

const check = async () => {
  if (!props.status.projectId) return
  checking.value = true
  try {
    const project = await api.projects.checkInstall(props.status.projectId)
    missing.value = (project.installCheck?.domains ?? [])
      .filter((entry) => entry.status !== 'found')
      .map((entry) => entry.domain)
  } catch (error) {
    toastError(t, 'onboarding.snippet.checkFailed', error)
  } finally {
    checking.value = false
  }
}

const ICONS: Record<OnboardingStep, string> = {
  client: 'lucide:building-2',
  project: 'lucide:panel-bottom',
  publish: 'lucide:upload',
  snippet: 'lucide:code-xml',
  consent: 'lucide:file-check-2',
}
</script>

<template>
  <section
    class="border-accent-fade rounded-panel border border-transparent"
    aria-labelledby="onboarding-title"
    data-onboarding
  >
    <header class="grid grid-cols-[minmax(0,1fr)] gap-1 px-5 pt-5 select-none">
      <div class="flex flex-wrap items-baseline justify-between gap-x-4">
        <h2
          id="onboarding-title"
          class="text-lg font-semibold text-primary"
        >
          {{ t('onboarding.title') }}
        </h2>
        <p class="text-sm text-muted tabular-nums">
          {{ t('onboarding.progress', { done: progress.done, total: progress.steps.length }) }}
        </p>
      </div>
      <p class="max-w-prose text-base text-pretty text-muted">{{ t('onboarding.description') }}</p>
    </header>

    <ol class="grid grid-cols-[minmax(0,1fr)] gap-1 p-3">
      <li
        v-for="step in progress.steps"
        :key="step.key"
        :data-step="step.key"
        :data-state="step.done ? 'done' : step.key === progress.current ? 'current' : 'open'"
        :aria-current="step.key === progress.current ? 'step' : undefined"
        class="flex min-w-0 gap-3 rounded-control px-2 py-2.5"
        :class="step.key === progress.current && 'bg-fill/60'"
      >
        <span
          class="mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full"
          :class="
            step.done
              ? 'bg-fill text-muted'
              : step.key === progress.current
                ? 'bg-accent text-accent-foreground'
                : 'bg-fill text-muted'
          "
          aria-hidden="true"
        >
          <Icon
            :name="step.done ? 'lucide:check' : ICONS[step.key]"
            size="14"
          />
        </span>

        <div class="grid min-w-0 flex-1 grid-cols-[minmax(0,1fr)] gap-2">
          <p class="flex flex-wrap items-baseline gap-x-2 text-base">
            <span
              class="font-medium"
              :class="
                step.done
                  ? 'text-muted'
                  : step.key === progress.current
                    ? 'text-primary'
                    : 'text-foreground'
              "
            >
              {{ t(`onboarding.steps.${step.key}.title`) }}
            </span>
            <span
              v-if="step.done"
              class="sr-only"
            >
              {{ t('onboarding.done') }}
            </span>
          </p>

          <template v-if="step.key === progress.current">
            <p class="max-w-prose text-base text-pretty text-muted">
              {{ t(`onboarding.steps.${step.key}.body`) }}
            </p>

            <div
              v-if="step.key === 'client'"
              class="flex"
            >
              <Button
                v-if="scope.canCreateClient.value"
                variant="accent"
                @click="scope.creating.value = 'client'"
              >
                <Icon name="lucide:plus" />
                {{ t('clients.create') }}
              </Button>
              <p
                v-else
                class="text-sm text-muted"
              >
                {{ t('onboarding.steps.client.ask') }}
              </p>
            </div>

            <div
              v-else-if="step.key === 'project'"
              class="flex"
            >
              <Button
                variant="accent"
                @click="scope.creating.value = 'project'"
              >
                <Icon name="lucide:plus" />
                {{ t('projects.create') }}
              </Button>
            </div>

            <div
              v-else-if="step.key === 'publish' && status.projectId"
              class="flex"
            >
              <Button
                variant="accent"
                as-child
              >
                <RouterLink :to="projectRoute(status.projectId)">
                  {{ t('onboarding.steps.publish.action') }}
                  <Icon name="lucide:arrow-right" />
                </RouterLink>
              </Button>
            </div>

            <div
              v-else-if="step.key === 'snippet'"
              class="grid grid-cols-[minmax(0,1fr)] gap-2"
            >
              <div class="flex items-start gap-2 rounded-control bg-fill p-1 pl-3">
                <code
                  class="min-w-0 flex-1 self-center overflow-x-auto py-1.5 font-mono text-sm whitespace-nowrap text-primary select-all"
                  data-snippet
                  >{{ snippet }}</code
                >
                <Button
                  variant="ghost"
                  size="sm"
                  @click="copy"
                >
                  <Icon name="lucide:copy" />
                  {{ t('actions.copy') }}
                </Button>
              </div>
              <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <Button
                  variant="accent"
                  :loading="checking"
                  @click="check"
                >
                  {{ t('onboarding.steps.snippet.action') }}
                </Button>
                <p
                  v-if="missing && missing.length > 0"
                  class="text-sm text-muted"
                  role="status"
                >
                  {{ t('onboarding.snippet.missing', { domains: missing.join(', ') }) }}
                </p>
              </div>
            </div>

            <p
              v-else-if="step.key === 'consent'"
              class="flex items-center gap-2 text-sm text-muted"
              role="status"
            >
              <Icon
                name="lucide:loader-circle"
                size="14"
                class="motion-safe:animate-spin"
                aria-hidden="true"
              />
              {{ t('onboarding.steps.consent.waiting') }}
            </p>
          </template>
        </div>
      </li>
    </ol>

    <footer class="flex justify-end border-t border-border px-3 py-2">
      <Button
        variant="ghost"
        size="sm"
        class="text-muted"
        @click="emit('dismiss')"
      >
        {{ t('onboarding.dismiss') }}
      </Button>
    </footer>
  </section>
</template>
