<script setup lang="ts">
import PageActions from '~/components/app/PageActions.vue'
import Icon from '~/components/Icon.vue'
import AddServiceDialog from '~/components/projects/AddServiceDialog.vue'
import CategoryDialog from '~/components/projects/CategoryDialog.vue'
import ManagedScriptDialog from '~/components/projects/ManagedScriptDialog.vue'
import SectionError from '~/components/projects/SectionError.vue'
import ServiceDialog from '~/components/projects/ServiceDialog.vue'
import ServiceLogo from '~/components/projects/ServiceLogo.vue'
import { Alert } from '~/components/ui/alert'
import { Badge } from '~/components/ui/badge'
import { Button } from '~/components/ui/button'
import { EmptyState } from '~/components/ui/empty-state'
import { Skeleton } from '~/components/ui/skeleton'
import { SimpleTooltip } from '~/components/ui/tooltip'
import { useConfirm } from '~/composables/useConfirm'
import { useProjectAccess } from '~/composables/useProjectAccess'
import { useReactiveMutation, useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * The project's categories in banner order, each with its services, and
 * for every service how its tag gets onto the site: crumb loads it as a
 * managed script, or the site keeps it in its own code, marked with the
 * service's key. Adding a service or a category asks visitors again on the
 * next publish; the publish review says so. A service from the catalogue
 * shows the entry's version it holds and, once the catalogue has a newer
 * one, what changed and a button to apply it to the draft.
 */
const props = defineProps<{ project: App.Data.ProjectData }>()

const { t } = useI18n()
const { confirm } = useConfirm()
const access = useProjectAccess(() => props.project)

const data = useReactiveQuery('projects.services', () => ({ projectId: props.project.id }))
const scripts = useReactiveQuery('managedScripts.list', () => ({ projectId: props.project.id }))
const templates = useReactiveQuery('managedScripts.templates')
const tcf = useReactiveQuery('tcfSettings.show', () => ({ projectId: props.project.id }))
const usesTcf = computed(() => tcf.data.value?.enabled === true && tcf.data.value.cmpId !== null)

const categories = computed(() => data.data.value?.categories ?? [])
const total = computed(() => data.data.value?.services.length ?? 0)

const groups = computed(() =>
  categories.value.map((category) => ({
    category,
    services: (data.data.value?.services ?? [])
      .filter((service) => service.categoryId === category.id)
      .map((service) => {
        const script = scripts.data.value?.find((row) => row.serviceId === service.id)
        const template = templates.data.value?.find(
          (entry) => entry.key === (script?.template ?? service.catalogKey)
        )
        return {
          service,
          script,
          template,
          // The IDs the agency filled in, as the line under the service shows them.
          ids: (template?.parameters ?? [])
            .map((parameter) => script?.parameters[parameter.key])
            .filter((value) => value !== undefined && value !== ''),
        }
      }),
  }))
)

const adding = ref(false)
const preselect = ref<string | null>(null)
const service = ref<App.Data.ServiceData | null>(null)
const draft = ref<App.Data.CatalogEntryData | null>(null)
const serviceOpen = ref(false)
const category = ref<App.Data.CategoryData | null>(null)
const categoryOpen = ref(false)
const script = ref<App.Data.ManagedScriptData | null>(null)
const scriptOpen = ref(false)

const removeService = useReactiveMutation('services.delete')
const removeCategory = useReactiveMutation('categories.delete')
const applyUpdate = useReactiveMutation('services.applyUpdate')
const applying = ref<string | null>(null)
const apply = (row: App.Data.ServiceData) => {
  applying.value = row.id
  applyUpdate.mutate({ id: row.id })
}

const add = (catalogKey: string | null = null) => {
  preselect.value = catalogKey
  adding.value = true
}
const editService = (
  row: App.Data.ServiceData | null,
  from: App.Data.CatalogEntryData | null = null
) => {
  service.value = row
  draft.value = from
  serviceOpen.value = true
}
const editCategory = (row: App.Data.CategoryData | null) => {
  category.value = row
  categoryOpen.value = true
}
const editScript = (row: App.Data.ManagedScriptData) => {
  script.value = row
  scriptOpen.value = true
}

const destroyService = async (row: App.Data.ServiceData, managed: boolean) => {
  if (
    await confirm({
      title: t('projects.services.deleteTitle'),
      message: t(
        managed ? 'projects.services.deleteManagedConfirm' : 'projects.services.deleteConfirm',
        { service: row.name }
      ),
      confirmLabel: t('actions.remove'),
      variant: 'destructive',
    })
  ) {
    removeService.mutate({ id: row.id })
  }
}

/** The empty state names the title row's action instead of repeating its button. */
const emptyDescription = computed(() =>
  access.canEdit.value
    ? `${t('projects.services.empty.description')} ${t('projects.services.empty.action')}`
    : t('projects.services.empty.description')
)

const categoryName = (row: App.Data.CategoryData) => row.name ?? t(`projects.categories.${row.key}`)
</script>

<template>
  <div class="grid gap-3">
    <PageActions v-if="access.canEdit.value">
      <Button
        variant="default"
        @click="editCategory(null)"
      >
        <Icon name="lucide:folder-plus" />
        <span class="max-sm:sr-only">{{ t('projects.categories.add') }}</span>
      </Button>
      <Button
        variant="primary"
        data-add-service
        @click="add()"
      >
        <Icon name="lucide:plus" />
        {{ t('projects.services.add') }}
      </Button>
    </PageActions>

    <div
      v-if="data.isPending.value"
      class="grid gap-3"
      aria-busy="true"
    >
      <Skeleton
        v-for="row in 4"
        :key="row"
        class="h-13 rounded-panel"
      />
    </div>

    <SectionError
      v-else-if="data.isError.value && !data.data.value"
      :title="t('projects.services.loadError')"
      @retry="data.refetch()"
    />

    <template v-else>
      <EmptyState
        v-if="total === 0"
        icon="lucide:blocks"
        :title="t('projects.services.empty.title')"
        :description="emptyDescription"
        data-empty
      />

      <section
        v-for="{ category: group, services } in groups"
        :key="group.id"
        class="overflow-hidden rounded-panel border border-panel-border bg-panel"
        :data-category="group.key"
      >
        <header class="flex min-h-13 flex-wrap items-center justify-between gap-2 py-2 pr-3 pl-4.5">
          <div class="flex min-w-0 flex-wrap items-center gap-x-2.5 gap-y-1 select-none">
            <h2 class="text-base font-semibold text-primary">{{ categoryName(group) }}</h2>
            <span class="text-sm text-muted tabular-nums">
              {{
                group.key === 'necessary'
                  ? t('projects.services.alwaysOn')
                  : t('projects.services.count', { count: services.length })
              }}
            </span>
            <Badge
              v-if="group.preselected && group.key !== 'necessary'"
              variant="surface"
              size="sm"
            >
              {{ t('projects.categories.preselected') }}
            </Badge>
          </div>
          <div
            v-if="access.canEdit.value && group.key !== 'necessary'"
            class="flex gap-1"
          >
            <SimpleTooltip :tooltip="t('projects.categories.editTitle')">
              <Button
                variant="ghost"
                size="toolbar"
                :aria-label="`${t('projects.categories.editTitle')}: ${categoryName(group)}`"
                @click="editCategory(group)"
              >
                <Icon name="lucide:pencil" />
              </Button>
            </SimpleTooltip>
            <SimpleTooltip
              v-if="!group.fixed"
              :tooltip="
                services.length > 0 ? t('projects.categories.removeFirst') : t('actions.remove')
              "
            >
              <Button
                variant="ghost"
                size="toolbar"
                :aria-label="`${t('actions.remove')}: ${categoryName(group)}`"
                :disabled="services.length > 0"
                @click="removeCategory.mutate({ id: group.id })"
              >
                <Icon name="lucide:trash-2" />
              </Button>
            </SimpleTooltip>
          </div>
        </header>

        <ul
          v-if="services.length > 0"
          class="divide-y divide-border/60 border-t border-border"
        >
          <li
            v-for="row in services"
            :key="row.service.id"
            class="flex items-start justify-between gap-x-4 gap-y-1 py-3 pr-3 pl-4.5"
            :data-service="row.service.key"
          >
            <div class="flex min-w-0 items-start gap-3">
              <ServiceLogo
                :logo-key="row.service.catalogKey"
                :name="row.service.name"
              />
              <div class="grid min-w-0 gap-1">
                <p class="truncate font-medium text-primary">{{ row.service.name }}</p>
                <p class="text-sm text-muted">
                  {{ row.service.vendor }} ·
                  {{ t('projects.services.cookieCount', { count: row.service.cookies.length }) }},
                  {{ t('projects.services.hostCount', { count: row.service.hosts.length }) }}
                  <span
                    v-if="row.service.catalogVersion"
                    class="tabular-nums"
                    data-catalog-version
                  >
                    · {{ t('projects.services.version', { version: row.service.catalogVersion }) }}
                  </span>
                </p>
                <p
                  v-if="usesTcf && row.service.load === 'tcf' && row.service.tcfVendor !== null"
                  class="flex items-center gap-2 text-sm text-primary"
                  data-load="tcf"
                >
                  <Icon
                    name="lucide:megaphone"
                    class="shrink-0 text-muted"
                    aria-hidden="true"
                  />
                  {{ t('projects.services.load.tcfShort') }}
                </p>
                <p
                  v-if="row.script"
                  class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-primary"
                  data-loading="managed"
                >
                  <span class="inline-flex items-center gap-2">
                    <Icon
                      name="lucide:file-code-2"
                      class="text-muted"
                      aria-hidden="true"
                    />
                    {{ t('projects.services.loadedByCrumb') }}
                  </span>
                  <code
                    v-for="value in row.ids"
                    :key="value"
                    class="font-mono text-sm break-all text-muted select-text"
                    >{{ value }}</code
                  >
                  <button
                    v-if="access.canEdit.value && row.ids.length > 0"
                    type="button"
                    class="cursor-pointer rounded-sm text-muted underline underline-offset-4 hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                    @click="editScript(row.script)"
                  >
                    {{ t('projects.services.changeId') }}
                  </button>
                </p>
                <p
                  v-else-if="group.key !== 'necessary'"
                  class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-muted"
                  data-loading="site"
                >
                  <span class="inline-flex items-center gap-2">
                    <Icon
                      name="lucide:code-xml"
                      aria-hidden="true"
                    />
                    {{ t('projects.services.loadedBySite') }}
                  </span>
                  <code class="font-mono text-sm break-all select-text"
                    >data-crumb="{{ row.service.key }}"</code
                  >
                  <button
                    v-if="access.canEdit.value && row.template && row.service.catalogKey"
                    type="button"
                    class="cursor-pointer rounded-sm underline underline-offset-4 hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                    @click="add(row.service.catalogKey)"
                  >
                    {{ t('projects.services.letCrumbLoad') }}
                  </button>
                </p>
                <Alert
                  v-if="row.service.catalogUpdate"
                  color="info"
                  icon="lucide:circle-arrow-up"
                  class="mt-1 text-primary"
                  data-catalog-update
                >
                  <div class="grid gap-1 text-sm">
                    <p class="font-medium">
                      {{
                        t('projects.services.updates.available', {
                          version: row.service.catalogUpdate.version,
                        })
                      }}
                    </p>
                    <ul
                      v-if="Object.keys(row.service.catalogUpdate.changes).length > 0"
                      class="grid gap-0.5"
                    >
                      <li
                        v-for="(text, version) in row.service.catalogUpdate.changes"
                        :key="version"
                      >
                        <span class="text-muted tabular-nums">{{ version }}</span> {{ text }}
                      </li>
                    </ul>
                    <p class="text-muted">
                      {{
                        row.service.catalogUpdate.major
                          ? t('projects.services.updates.major')
                          : t('projects.services.updates.draft')
                      }}
                    </p>
                    <Button
                      v-if="access.canEdit.value"
                      size="sm"
                      class="mt-1 justify-self-start"
                      :loading="applyUpdate.isPending.value && applying === row.service.id"
                      @click="apply(row.service)"
                    >
                      {{ t('projects.services.updates.apply') }}
                    </Button>
                  </div>
                </Alert>
              </div>
            </div>
            <div
              v-if="access.canEdit.value"
              class="flex shrink-0 gap-1"
            >
              <SimpleTooltip :tooltip="t('projects.services.editTitle')">
                <Button
                  variant="ghost"
                  size="toolbar"
                  :aria-label="`${t('projects.services.editTitle')}: ${row.service.name}`"
                  @click="editService(row.service)"
                >
                  <Icon name="lucide:pencil" />
                </Button>
              </SimpleTooltip>
              <SimpleTooltip :tooltip="t('actions.remove')">
                <Button
                  variant="ghost"
                  size="toolbar"
                  :aria-label="`${t('actions.remove')}: ${row.service.name}`"
                  @click="destroyService(row.service, row.script !== undefined)"
                >
                  <Icon name="lucide:trash-2" />
                </Button>
              </SimpleTooltip>
            </div>
          </li>
        </ul>
      </section>
    </template>

    <AddServiceDialog
      v-model:open="adding"
      :project="project"
      :preselect="preselect"
      @custom="editService(null)"
      @customize="(entry) => editService(null, entry)"
    />
    <ServiceDialog
      v-model:open="serviceOpen"
      :project-id="project.id"
      :categories="categories"
      :service="service"
      :draft="draft"
      :draft-catalog-key="draft?.key"
      :uses-tcf="usesTcf"
    />
    <CategoryDialog
      v-model:open="categoryOpen"
      :project-id="project.id"
      :category="category"
    />
    <ManagedScriptDialog
      v-model:open="scriptOpen"
      :templates="templates.data.value ?? []"
      :script="script"
    />
  </div>
</template>
