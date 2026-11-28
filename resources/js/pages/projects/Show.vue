<script setup lang="ts">
import ProjectConsent from '~/components/consent/ProjectConsent.vue'
import CookieEmbedSnippet from '~/components/projects/CookieEmbedSnippet.vue'
import EmbedSnippet from '~/components/projects/EmbedSnippet.vue'
import ManagedScriptsEditor from '~/components/projects/ManagedScriptsEditor.vue'
import PolicyEditor from '~/components/projects/PolicyEditor.vue'
import ProjectSettings from '~/components/projects/ProjectSettings.vue'
import PublicationHistory from '~/components/projects/PublicationHistory.vue'
import PublishPanel from '~/components/projects/PublishPanel.vue'
import ServicesEditor from '~/components/projects/ServicesEditor.vue'
import TcfEditor from '~/components/projects/TcfEditor.vue'
import TextsEditor from '~/components/projects/TextsEditor.vue'
import ThemeEditor from '~/components/projects/ThemeEditor.vue'
import ScansPanel from '~/components/scans/ScansPanel.vue'
import { Skeleton } from '~/components/ui/skeleton'
import { Tabs, TabsList, TabsTrigger } from '~/components/ui/tabs'
import { useAuth } from '~/composables/useAuth'
import { usePageMeta } from '~/composables/usePageMeta'
import { hasAbilityRequirement } from '~/lib/access-control'
import { useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * One project: publishing and installing it, and one tab per thing that
 * goes into its banner. The tab is in the URL, so a reload or a shared
 * link opens the same one.
 */
const { t } = useI18n()
const route = useRoute()
const router = useRouter()

const ALL_TABS = [
  'overview',
  'services',
  'scripts',
  'scans',
  'texts',
  'theme',
  'policy',
  'tcf',
  'consent',
  'settings',
] as const
type Tab = (typeof ALL_TABS)[number]

const auth = useAuth()
const TABS = computed(() =>
  ALL_TABS.filter(
    (name) => name !== 'consent' || hasAbilityRequirement(auth.me.value, 'consent.view')
  )
)

const id = computed(() => String(route.params.id))
const project = useReactiveQuery('projects.show', () => ({ projectId: id.value }))

const tab = computed<Tab>({
  get: () => TABS.value.find((candidate) => candidate === route.query.tab) ?? 'overview',
  set: (value) =>
    router.replace({ query: { ...route.query, tab: value === 'overview' ? undefined : value } }),
})

usePageMeta(() => ({
  title: project.data.value?.name ?? t('projects.title'),
  description: project.data.value
    ? `${project.data.value.clientName} · ${project.data.value.domains.join(', ')}`
    : undefined,
}))
</script>

<template>
  <div class="grid gap-6">
    <div class="scroll-fade-x -mx-shell-gutter-x overflow-x-auto px-shell-gutter-x">
      <Tabs v-model="tab">
        <TabsList>
          <TabsTrigger
            v-for="name in TABS"
            :key="name"
            :value="name"
          >
            {{ t(`projects.tabs.${name}`) }}
          </TabsTrigger>
        </TabsList>
      </Tabs>
    </div>

    <div
      v-if="!project.data.value"
      class="grid gap-3"
    >
      <Skeleton class="h-32 rounded-panel" />
      <Skeleton class="h-48 rounded-panel" />
    </div>

    <template v-else>
      <div
        v-if="tab === 'overview'"
        class="grid gap-8 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]"
      >
        <div class="grid content-start gap-6">
          <PublishPanel :project="project.data.value" />
          <PublicationHistory :project-id="project.data.value.id" />
        </div>
        <div class="grid content-start gap-6">
          <EmbedSnippet :project="project.data.value" />
          <CookieEmbedSnippet />
        </div>
      </div>
      <ServicesEditor
        v-else-if="tab === 'services'"
        :project="project.data.value"
      />
      <ManagedScriptsEditor
        v-else-if="tab === 'scripts'"
        :project="project.data.value"
      />
      <ScansPanel
        v-else-if="tab === 'scans'"
        :project="project.data.value"
      />
      <TextsEditor
        v-else-if="tab === 'texts'"
        :project="project.data.value"
      />
      <ThemeEditor
        v-else-if="tab === 'theme'"
        :project="project.data.value"
      />
      <PolicyEditor
        v-else-if="tab === 'policy'"
        :project="project.data.value"
      />
      <TcfEditor
        v-else-if="tab === 'tcf'"
        :project="project.data.value"
      />
      <ProjectConsent
        v-else-if="tab === 'consent'"
        :project="project.data.value"
      />
      <ProjectSettings
        v-else
        :project="project.data.value"
      />
    </template>
  </div>
</template>
