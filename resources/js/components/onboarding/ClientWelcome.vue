<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import { Button } from '~/components/ui/button'
import { useFormat } from '~/composables/useFormat'
import { projectRoute } from '~/lib/project-routes'
import { useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * What a client's person sees first: whose banners these are and what they
 * may do with them, in a sentence, until they put it away. Publishes that
 * wait for their approval stay listed for as long as they wait, each with
 * the way to the project.
 */
const props = defineProps<{
  client: App.Data.ClientRefData
  team: string
  name: string
  /** Whether the welcome itself is still shown; the approvals do not depend on it. */
  greeting: boolean
}>()
const emit = defineEmits<{ dismiss: [] }>()

const { t } = useI18n()
const { relative } = useFormat()

const attention = useReactiveQuery('projects.attention', () => ({ clientId: props.client.id }), {
  list: true,
})

const waiting = computed(() =>
  props.client.rights === 'approve'
    ? (attention.data.value ?? []).flatMap((project) => {
        const issue = project.issues.find((entry) => entry.type === 'approval')
        return issue ? [{ ...project, since: issue.at }] : []
      })
    : []
)
</script>

<template>
  <section
    v-if="greeting || waiting.length > 0"
    class="border-accent-fade rounded-panel border border-transparent"
    aria-labelledby="client-welcome-title"
    data-client-welcome
  >
    <header
      v-if="greeting"
      class="flex flex-wrap items-start gap-x-4 gap-y-2 p-5 select-none"
    >
      <div class="grid min-w-0 flex-1 gap-1 max-sm:basis-full">
        <h2
          id="client-welcome-title"
          class="text-lg font-semibold text-primary"
        >
          {{ t('onboarding.client.title', { name }) }}
        </h2>
        <p class="max-w-prose text-base text-pretty text-muted">
          {{ t('onboarding.client.intro', { team, client: client.name }) }}
          {{ t(`onboarding.client.rights.${client.rights}`) }}
        </p>
      </div>
      <Button
        size="sm"
        @click="emit('dismiss')"
      >
        {{ t('onboarding.client.dismiss') }}
      </Button>
    </header>

    <div
      v-if="waiting.length > 0"
      class="grid gap-2 p-5"
      :class="greeting && 'border-t border-border'"
    >
      <h2
        :id="greeting ? undefined : 'client-welcome-title'"
        class="text-base font-semibold text-primary select-none"
      >
        {{ t('onboarding.client.waiting', { count: waiting.length }) }}
      </h2>
      <ul class="grid gap-1">
        <li
          v-for="project in waiting"
          :key="project.projectId"
          class="flex flex-wrap items-center gap-x-3 gap-y-1"
        >
          <Icon
            name="lucide:hourglass"
            size="16"
            class="text-warning"
            aria-hidden="true"
          />
          <span class="min-w-40 flex-1 text-base">
            <span class="font-medium text-primary">{{ project.projectName }}</span>
            <span
              v-if="project.since"
              class="ml-2 text-muted"
            >
              {{ t('onboarding.client.since', { time: relative(project.since) }) }}
            </span>
          </span>
          <Button
            variant="accent"
            size="sm"
            as-child
          >
            <RouterLink :to="projectRoute(project.projectId)">
              {{ t('onboarding.client.review') }}
              <Icon name="lucide:arrow-right" />
            </RouterLink>
          </Button>
        </li>
      </ul>
    </div>
  </section>
</template>
