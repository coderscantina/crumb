<script setup lang="ts">
import { ValidationError } from '@kit/reactive-vue'

import Icon from '~/components/Icon.vue'
import CodeSnippet from '~/components/projects/CodeSnippet.vue'
import ScriptParameters from '~/components/projects/ScriptParameters.vue'
import ServiceLogo from '~/components/projects/ServiceLogo.vue'
import ServicePlacement from '~/components/projects/ServicePlacement.vue'
import { Button } from '~/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '~/components/ui/dialog'
import { SelectField } from '~/components/ui/form'
import { Skeleton } from '~/components/ui/skeleton'
import { Switch } from '~/components/ui/switch'
import { Tabs, TabsList, TabsTrigger } from '~/components/ui/tabs'
import { useReactiveMutation, useReactiveQuery } from '~/lib/reactive'
import { entryForProject, retentionParts, searchCatalog } from '~/lib/service-catalog'
import { useI18n } from '~/plugins/i18n'

/**
 * Adds services from the catalogue, one after another without leaving the
 * dialog: search, pick, fill the vendor's ID where crumb can load the tag
 * itself, add, and the search is ready for the next one. The second step
 * shows what the service brings (cookies, hosts) and where visitors find it
 * in the banner. `custom` asks the parent for the form of a service the
 * catalogue does not have.
 */
const props = defineProps<{
  project: App.Data.ProjectData
  /** Only the services crumb can load a tag for: the Scripts section's view. */
  managedOnly?: boolean
  /** A catalogue key to open on directly, as a scan finding does. */
  preselect?: string | null
}>()
const open = defineModel<boolean>('open', { default: false })
const emit = defineEmits<{ custom: []; customize: [entry: App.Data.CatalogEntryData] }>()

const { t } = useI18n()
// Written in two parts, or the SFC parser takes it for the end of this block.
const END = '<' + '/script>'

const catalog = useReactiveQuery('services.catalog', undefined, { enabled: open })
const templates = useReactiveQuery('managedScripts.templates', undefined, { enabled: open })
const services = useReactiveQuery('projects.services', () => ({ projectId: props.project.id }))
const scripts = useReactiveQuery('managedScripts.list', () => ({ projectId: props.project.id }))
/** The catalogue as this project adds it: the site's own cookies name its client as their vendor. */
const entries = computed(() =>
  catalog.data.value?.map((entry) => entryForProject(entry, props.project))
)

const term = ref('')
const filter = ref('all')
const active = ref(0)
const picked = ref<App.Data.CatalogEntryData | null>(null)
const added = ref<string | null>(null)

const searchField = ref<HTMLInputElement | null>(null)
const listbox = ref<HTMLElement | null>(null)
const form = ref<HTMLFormElement | null>(null)
const parameters = ref<InstanceType<typeof ScriptParameters> | null>(null)

const templateOf = (key: string) => templates.data.value?.find((entry) => entry.service === key)
const serviceOf = (key: string) =>
  services.data.value?.services.find((service) => service.catalogKey === key)
const isManaged = (service: App.Data.ServiceData | undefined) =>
  service !== undefined && (scripts.data.value ?? []).some((row) => row.serviceId === service.id)

const categories = computed(() => services.data.value?.categories ?? [])
const categoryName = (key: string) => {
  const category = categories.value.find((candidate) => candidate.key === key)
  return category?.name ?? t(`projects.categories.${key}`)
}

/** The catalogue's categories this project has, in banner order. */
const filters = computed(() => {
  const used = new Set((catalog.data.value ?? []).map((entry) => entry.category))
  return categories.value
    .filter((category) => used.has(category.key))
    .map((category) => category.key)
})

const rows = computed(() =>
  searchCatalog(entries.value ?? [], term.value)
    .filter((entry) => filter.value === 'all' || entry.category === filter.value)
    .filter((entry) => !props.managedOnly || templateOf(entry.key) !== undefined)
    .map((entry) => {
      const service = serviceOf(entry.key)
      const template = templateOf(entry.key)
      return {
        entry,
        template,
        // Nothing left to add: the service is there, and so is its tag if it can have one.
        done: service !== undefined && (template === undefined || isManaged(service)),
        partial: service !== undefined,
      }
    })
)

/** The first row that can still be picked: Enter should never land on one that is done. */
const firstOpen = () =>
  Math.max(
    rows.value.findIndex((row) => !row.done),
    0
  )

watch([term, filter, () => rows.value.length], () => {
  active.value = firstOpen()
})

const activeRow = computed(() => rows.value[active.value])
const pickActive = () => {
  if (activeRow.value && !activeRow.value.done) pick(activeRow.value.entry)
}

const move = (step: number) => {
  const count = rows.value.length
  if (count === 0) return
  // Skip what is already in the project, unless nothing else is left.
  let next = active.value
  for (let tries = 0; tries < count; tries++) {
    next = (next + step + count) % count
    if (!rows.value[next]?.done) break
  }
  active.value = next
  void nextTick(() =>
    listbox.value?.querySelector('[data-active="true"]')?.scrollIntoView({ block: 'nearest' })
  )
}

// The second step: one catalogue entry, configured.
const managed = ref(false)
const values = ref<Record<string, string>>({})
const categoryId = ref('')

const template = computed(() => (picked.value ? templateOf(picked.value.key) : undefined))
const existing = computed(() => (picked.value ? serviceOf(picked.value.key) : undefined))
const defaultCategoryId = (entry: App.Data.CatalogEntryData) =>
  categories.value.find((category) => category.key === entry.category)?.id ?? ''

const pick = (entry: App.Data.CatalogEntryData) => {
  const found = templateOf(entry.key)
  picked.value = entry
  added.value = null
  // A tag with an ID is the reason to pick a template; a bare library is opt-in.
  managed.value =
    found !== undefined && (serviceOf(entry.key) !== undefined || found.parameters.length > 0)
  values.value = Object.fromEntries(
    (found?.parameters ?? []).map((parameter) => [parameter.key, parameter.default ?? ''])
  )
  categoryId.value = serviceOf(entry.key)?.categoryId ?? defaultCategoryId(entry)
  createService.reset()
  createScript.reset()
  void nextTick(() =>
    (
      form.value?.querySelector<HTMLElement>('input:not([readonly])') ??
      form.value?.querySelector<HTMLElement>('button[type="submit"]')
    )?.focus()
  )
}

const back = () => {
  picked.value = null
  active.value = firstOpen()
  void nextTick(() => searchField.value?.focus())
}

watch(open, (value) => {
  if (!value) return
  term.value = ''
  filter.value = 'all'
  added.value = null
  picked.value = null
})

// A finding names its entry before the catalogue has loaded.
watch(
  () => [open.value, props.preselect, entries.value, templates.data.value] as const,
  ([isOpen, key, list, loaded]) => {
    if (!isOpen || !key || !list || !loaded || picked.value) return
    const entry = list.find((candidate) => candidate.key === key)
    if (entry) pick(entry)
  },
  { immediate: true }
)

const createService = useReactiveMutation('services.create')
const createScript = useReactiveMutation('managedScripts.create')
const saving = computed(() => createService.isPending.value || createScript.isPending.value)

const failure = computed(() => createScript.error.value ?? createService.error.value)
const parameterError = (key: string) =>
  failure.value instanceof ValidationError ? failure.value.first(`parameters.${key}`) : undefined
/** What the server refused that no field shows, such as a key that is taken. */
const formError = computed(() => {
  if (!(failure.value instanceof ValidationError)) return undefined
  const [field, messages] = Object.entries(failure.value.errors)[0] ?? []
  return field?.startsWith('parameters.') ? undefined : messages?.[0]
})

const submit = async () => {
  const entry = picked.value
  if (!entry || saving.value) return
  if (managed.value && parameters.value && !parameters.value.validate()) return

  try {
    // The script mutation adds the service itself, in the catalogue's category.
    const ownService =
      !existing.value && (!managed.value || categoryId.value !== defaultCategoryId(entry))
    if (ownService) {
      await createService.mutateAsync({
        ...entry,
        projectId: props.project.id,
        categoryId: categoryId.value,
        catalogKey: entry.key,
      })
    }
    if (managed.value && template.value) {
      await createScript.mutateAsync({
        projectId: props.project.id,
        template: template.value.key,
        parameters: values.value,
      })
    }
  } catch {
    // The mutation holds the error for the form and the toast has said it.
    return
  }

  // Opened for one service, as from a scan finding: that was the job.
  if (props.preselect) {
    open.value = false
    return
  }

  added.value = entry.name
  term.value = ''
  back()
}

const markup = computed(() =>
  picked.value
    ? `<script type="text/plain" data-crumb="${picked.value.key}" src="…">${END}\n<iframe data-crumb="${picked.value.key}" data-src="…" style="width:100%;aspect-ratio:16/9;border:0"></iframe>`
    : ''
)

const retention = (days: number | null) => {
  const { unit, count } = retentionParts(days)
  return t(`projects.services.retentionUnits.${unit}`, { count })
}

const custom = () => {
  open.value = false
  emit('custom')
}

/** The full form, prefilled from the catalogue: for a site whose markup uses another key or host. */
const customize = () => {
  if (!picked.value) return
  open.value = false
  emit('customize', picked.value)
}
</script>

<template>
  <Dialog v-model:open="open">
    <DialogContent
      class="max-w-2xl"
      body-class="content-start"
      @escape-key-down="
        (event) => {
          if (picked && !preselect) {
            event.preventDefault()
            back()
          }
        }
      "
    >
      <template v-if="picked === null">
        <div class="grid gap-1 pr-8">
          <DialogTitle>
            {{
              managedOnly ? t('projects.scripts.createTitle') : t('projects.services.createTitle')
            }}
          </DialogTitle>
          <DialogDescription>
            {{ managedOnly ? t('projects.scripts.pickHint') : t('projects.services.pickHint') }}
          </DialogDescription>
        </div>

        <div class="grid gap-2">
          <div
            class="flex h-10 items-center gap-2 rounded-control bg-input px-3 focus-within:shadow-[inset_0_0_0_1px_var(--color-ring)]"
          >
            <Icon
              name="lucide:search"
              class="shrink-0 text-muted"
              aria-hidden="true"
            />
            <input
              ref="searchField"
              v-model="term"
              type="search"
              role="combobox"
              autofocus
              autocomplete="off"
              spellcheck="false"
              class="h-full min-w-0 flex-1 bg-transparent text-primary outline-none placeholder:text-muted [&::-webkit-search-cancel-button]:hidden"
              aria-controls="service-catalog-list"
              :aria-expanded="true"
              :aria-activedescendant="
                activeRow ? `service-option-${activeRow.entry.key}` : undefined
              "
              :aria-label="t('projects.services.search')"
              :placeholder="t('projects.services.search')"
              @keydown.down.prevent="move(1)"
              @keydown.up.prevent="move(-1)"
              @keydown.enter.prevent="pickActive"
            />
          </div>
          <Tabs
            v-model="filter"
            class="min-w-0"
          >
            <TabsList :aria-label="t('projects.services.fields.category')">
              <TabsTrigger value="all">{{ t('projects.services.all') }}</TabsTrigger>
              <TabsTrigger
                v-for="key in filters"
                :key="key"
                :value="key"
              >
                {{ categoryName(key) }}
              </TabsTrigger>
            </TabsList>
          </Tabs>
        </div>

        <p
          class="flex min-h-6 items-center gap-2 text-sm text-muted"
          aria-live="polite"
        >
          <template v-if="added">
            <Icon
              name="lucide:check"
              class="text-success"
              aria-hidden="true"
            />
            <span class="text-primary">{{ t('projects.services.added', { service: added }) }}</span>
          </template>
          <template v-else-if="catalog.data.value">
            {{ t('projects.services.resultCount', { count: rows.length }) }}
          </template>
        </p>

        <div
          v-if="catalog.isPending.value || templates.isPending.value"
          class="grid h-[min(24rem,45dvh)] content-start gap-1.5"
          aria-busy="true"
        >
          <Skeleton
            v-for="row in 6"
            :key="row"
            class="h-12"
          />
        </div>
        <ul
          v-else
          id="service-catalog-list"
          ref="listbox"
          role="listbox"
          class="-mx-1 grid h-[min(24rem,45dvh)] content-start gap-0.5 overflow-y-auto px-1"
          :aria-label="t('projects.services.catalog')"
        >
          <li
            v-for="(row, index) in rows"
            :id="`service-option-${row.entry.key}`"
            :key="row.entry.key"
            role="option"
            class="flex min-h-12 items-center gap-3 rounded-control px-3 py-1.5 transition-colors duration-100"
            :class="[
              row.done ? 'cursor-default' : 'cursor-pointer',
              index === active ? 'bg-accent text-accent-foreground' : '',
            ]"
            :aria-selected="index === active"
            :aria-disabled="row.done"
            :data-active="index === active"
            :data-service="row.entry.key"
            @mousemove="row.done || (active = index)"
            @click="row.done || pick(row.entry)"
          >
            <ServiceLogo
              :logo-key="row.entry.key"
              :name="row.entry.name"
            />
            <span class="grid min-w-0 flex-1">
              <span
                class="truncate font-medium"
                :class="row.done && index !== active ? 'text-muted' : ''"
                >{{ row.entry.name }}</span
              >
              <span
                class="truncate text-sm"
                :class="index === active ? 'text-accent-foreground/80' : 'text-muted'"
                >{{ row.entry.vendor }}</span
              >
            </span>
            <span
              class="flex shrink-0 items-center gap-2 text-sm"
              :class="index === active ? 'text-accent-foreground/80' : 'text-muted'"
            >
              <span class="max-sm:hidden">{{ categoryName(row.entry.category) }}</span>
              <span
                v-if="row.done"
                class="flex items-center gap-1"
              >
                <Icon
                  name="lucide:check"
                  aria-hidden="true"
                />
                {{ t('projects.services.inProject') }}
              </span>
              <Icon
                v-else-if="row.template"
                name="lucide:file-code-2"
                :aria-label="t('projects.services.hasTag')"
                :title="t('projects.services.hasTag')"
              />
            </span>
          </li>
          <li
            v-if="rows.length === 0"
            class="grid justify-items-center gap-2 px-3 py-10 text-center"
          >
            <p class="font-medium text-primary">{{ t('projects.services.noMatches', { term }) }}</p>
            <p class="max-w-prose text-sm text-muted">{{ t('projects.services.noMatchesHint') }}</p>
          </li>
        </ul>

        <div class="flex flex-wrap items-center justify-between gap-2">
          <Button
            v-if="!managedOnly"
            variant="outline"
            @click="custom"
          >
            <Icon name="lucide:pencil-line" />
            {{ t('projects.services.custom') }}
          </Button>
          <Button
            variant="primary"
            class="ml-auto"
            @click="open = false"
          >
            {{ t('projects.review.done.close') }}
          </Button>
        </div>
      </template>

      <form
        v-else
        ref="form"
        class="grid gap-5"
        data-service-configure
        @submit.prevent="submit"
      >
        <div class="flex items-start gap-2 pr-8">
          <Button
            v-if="!preselect"
            type="button"
            variant="ghost"
            size="icon"
            class="-ml-2 shrink-0"
            :aria-label="t('projects.services.backToList')"
            @click="back"
          >
            <Icon name="lucide:arrow-left" />
          </Button>
          <ServiceLogo
            :logo-key="picked.key"
            :name="picked.name"
          />
          <div class="grid min-w-0 gap-1">
            <DialogTitle>{{ picked.name }}</DialogTitle>
            <DialogDescription>{{ picked.vendor }} · {{ picked.description }}</DialogDescription>
          </div>
        </div>

        <div class="grid gap-5 sm:grid-cols-[minmax(0,1fr)_minmax(0,15rem)]">
          <div class="grid content-start gap-5">
            <label
              v-if="template"
              class="flex items-start justify-between gap-4"
            >
              <span class="grid gap-0.5">
                <span class="font-medium text-primary">{{ t('projects.services.managed') }}</span>
                <span class="text-sm text-pretty text-muted">
                  {{ t('projects.services.managedHint') }}
                </span>
              </span>
              <Switch
                v-model="managed"
                class="mt-1"
              />
            </label>

            <template v-if="template && managed">
              <ScriptParameters
                ref="parameters"
                v-model="values"
                :template="template"
                :errors="parameterError"
              />
              <p
                v-if="template.note"
                class="text-sm text-pretty text-muted"
              >
                {{ template.note }}
              </p>
            </template>
            <div
              v-else
              class="grid gap-2"
            >
              <p class="text-sm text-pretty text-muted">{{ t('projects.services.markHint') }}</p>
              <CodeSnippet
                :code="markup"
                :label="t('projects.embed.markup')"
              />
            </div>

            <SelectField
              v-if="!existing"
              id="add-service-category"
              v-model="categoryId"
              name="categoryId"
              :label="t('projects.services.fields.category')"
              :options="
                categories.map((category) => ({
                  value: category.id,
                  label: category.name ?? t(`projects.categories.${category.key}`),
                }))
              "
            />

            <p
              v-if="formError"
              class="text-sm text-destructive"
              role="alert"
            >
              {{ formError }}
            </p>
          </div>

          <div class="grid content-start gap-4 text-sm">
            <div class="grid gap-1.5">
              <h3 class="font-medium text-muted select-none">
                {{ t('projects.services.placement') }}
              </h3>
              <ServicePlacement
                :categories="categories"
                :services="services.data.value?.services ?? []"
                :adding="{ name: picked.name, categoryId }"
              />
            </div>
            <div
              v-if="picked.cookies.length > 0"
              class="grid gap-1.5"
            >
              <h3 class="font-medium text-muted select-none">
                {{ t('projects.services.fields.cookies') }}
              </h3>
              <ul class="grid gap-1">
                <li
                  v-for="cookie in picked.cookies"
                  :key="cookie.name"
                  class="flex items-baseline justify-between gap-3"
                >
                  <code class="font-mono break-all text-primary select-text">{{
                    cookie.name
                  }}</code>
                  <span class="shrink-0 text-muted tabular-nums">{{
                    retention(cookie.retentionDays)
                  }}</span>
                </li>
              </ul>
            </div>
            <div
              v-if="picked.hosts.length > 0"
              class="grid gap-1.5"
            >
              <h3 class="font-medium text-muted select-none">
                {{ t('projects.services.fields.hosts') }}
              </h3>
              <ul class="grid gap-1">
                <li
                  v-for="host in picked.hosts"
                  :key="host"
                  class="font-mono break-all text-primary select-text"
                >
                  {{ host }}
                </li>
              </ul>
            </div>
            <a
              v-if="template"
              :href="template.source"
              target="_blank"
              rel="noreferrer"
              class="justify-self-start rounded-sm text-muted underline underline-offset-4 hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
              >{{ t('projects.scripts.source') }}</a
            >
          </div>
        </div>

        <div class="flex flex-wrap justify-end gap-2">
          <Button
            v-if="!existing && !managedOnly"
            type="button"
            variant="outline"
            class="mr-auto"
            @click="customize"
          >
            {{ t('projects.services.changeDetails') }}
          </Button>
          <Button
            type="button"
            variant="ghost"
            @click="preselect ? (open = false) : back()"
          >
            {{ preselect ? t('actions.cancel') : t('projects.services.backToList') }}
          </Button>
          <Button
            variant="primary"
            type="submit"
            :loading="saving"
            :disabled="existing !== undefined && !managed"
          >
            {{ existing ? t('projects.services.addTag') : t('projects.services.add') }}
          </Button>
        </div>
      </form>
    </DialogContent>
  </Dialog>
</template>
