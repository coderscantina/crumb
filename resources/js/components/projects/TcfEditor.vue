<script setup lang="ts">
import { type ConflictError, ValidationError } from '@kit/reactive-vue'

import Icon from '~/components/Icon.vue'
import EditorBar from '~/components/projects/EditorBar.vue'
import SectionError from '~/components/projects/SectionError.vue'
import StatPanel from '~/components/stats/StatPanel.vue'
import { Checkbox } from '~/components/ui/checkbox'
import { EmptyState } from '~/components/ui/empty-state'
import { ComboboxField, SelectField } from '~/components/ui/form'
import { Skeleton } from '~/components/ui/skeleton'
import { Switch } from '~/components/ui/switch'
import { useFormat } from '~/composables/useFormat'
import { useProjectAccess } from '~/composables/useProjectAccess'
import { useUnsavedChanges } from '~/composables/useUnsavedChanges'
import { useReactiveForm, useReactiveMutation, useReactiveQuery } from '~/lib/reactive'
import { countryOptions } from '~/lib/regions'
import { sameJson } from '~/lib/same-json'
import { useI18n } from '~/plugins/i18n'

/**
 * IAB TCF for one project (decision 0007): whether the banner runs TCF, the
 * vendors of the Global Vendor List the publisher works with, the
 * publisher's country, and which vendor each service belongs to. TCF only
 * reaches the published banner when the installation has a CMP ID; without
 * one this section only says so.
 */
const props = defineProps<{ project: App.Data.ProjectData }>()

const { t, locale } = useI18n()
const { date } = useFormat()
const access = useProjectAccess(() => props.project)

/** How many vendors the list draws at once; the search narrows the rest. */
const SHOWN = 60
const NONE = 'none'

const data = useReactiveQuery('tcfSettings.show', () => ({ projectId: props.project.id }))
const list = useReactiveQuery('tcfSettings.vendors')

const form = useReactiveForm(() => data.data.value, {
  fields: ['enabled', 'vendors', 'publisherCountryCode', 'services'],
  identity: (row) => row.projectId,
  equals: sameJson,
})
const tcf = form.fields

const names = computed(
  () => new Map((list.data.value ?? []).map((vendor) => [vendor.id, vendor.name]))
)
const selected = computed(() => new Set(tcf.vendors ?? []))

const search = ref('')
const selectedOnly = ref(false)
const matches = computed(() => {
  const term = search.value.trim().toLowerCase()
  const found = (list.data.value ?? [])
    .filter((vendor) => !selectedOnly.value || selected.value.has(vendor.id))
    .filter(
      (vendor) =>
        term === '' || vendor.name.toLowerCase().includes(term) || String(vendor.id) === term
    )
  return { shown: found.slice(0, SHOWN), total: found.length }
})

const toggleVendor = (id: number, on: boolean) => {
  const vendors = new Set(tcf.vendors)
  if (on) vendors.add(id)
  else vendors.delete(id)
  tcf.vendors = [...vendors].sort((a, b) => a - b)
  // A service cannot belong to a vendor the project no longer works with.
  tcf.services = tcf.services.map((service) =>
    service.tcfVendor !== null && !vendors.has(service.tcfVendor)
      ? { ...service, tcfVendor: null }
      : service
  )
}

const setServiceVendor = (id: string, value: string) => {
  tcf.services = tcf.services.map((service) =>
    service.id === id ? { ...service, tcfVendor: value === NONE ? null : Number(value) } : service
  )
}

const save = useReactiveMutation('tcfSettings.update', {
  onSuccess: (settings) => form.apply(settings),
  onConflict: (error: ConflictError<App.Data.TcfSettingData>) => form.apply(error.current),
})

const errors = computed(() =>
  save.error.value instanceof ValidationError ? save.error.value.errors : {}
)
const fieldError = (field: string) =>
  errors.value[field]?.[0] ??
  Object.entries(errors.value).find(([key]) => key.startsWith(`${field}.`))?.[1][0]

useUnsavedChanges(() => form.isDirty.value)

const submit = () => {
  if (!form.base.value) return
  save.mutate({
    projectId: props.project.id,
    version: form.base.value.version,
    enabled: tcf.enabled,
    vendors: tcf.vendors,
    publisherCountryCode: tcf.publisherCountryCode || null,
    services: tcf.services.map(({ id, tcfVendor }) => ({ id, tcfVendor })),
  })
}

const countries = computed(() => countryOptions(locale.value))
const serviceOptions = computed(() => [
  { value: NONE, label: t('projects.tcf.noVendor') },
  ...(tcf.vendors ?? []).map((id) => ({
    value: String(id),
    label: names.value.get(id) ?? `#${id}`,
  })),
])
</script>

<template>
  <div
    v-if="data.isPending.value"
    class="grid gap-3 lg:grid-cols-2"
    aria-busy="true"
  >
    <Skeleton class="h-56 rounded-panel" />
    <Skeleton class="h-96 rounded-panel" />
  </div>

  <SectionError
    v-else-if="!form.base.value"
    :title="t('projects.tcf.loadError')"
    @retry="data.refetch()"
  />

  <EmptyState
    v-else-if="form.base.value.cmpId === null"
    icon="lucide:megaphone-off"
    :title="t('projects.tcf.offTitle')"
    :description="t('projects.tcf.off')"
    class="mx-auto max-w-2xl"
  />

  <form
    v-else
    class="grid gap-3 lg:grid-cols-2 lg:items-start"
    @submit.prevent="submit"
  >
    <div class="grid content-start gap-3">
      <StatPanel :title="t('projects.tcf.title')">
        <div class="grid gap-4">
          <p class="text-sm text-pretty text-muted">{{ t('projects.tcf.description') }}</p>
          <label
            class="flex cursor-pointer items-start justify-between gap-4 rounded-control px-3 py-3 shadow-[inset_0_0_0_1px_var(--color-border)]"
          >
            <span class="grid gap-0.5">
              <span class="font-medium text-primary">{{ t('projects.tcf.enabled') }}</span>
              <span class="text-sm text-pretty text-muted">{{
                t('projects.tcf.enabledHint')
              }}</span>
            </span>
            <Switch
              v-model="tcf.enabled"
              class="mt-1"
              :disabled="!access.canEdit.value"
            />
          </label>
          <p
            v-if="fieldError('enabled')"
            class="text-sm text-destructive"
          >
            {{ fieldError('enabled') }}
          </p>

          <ComboboxField
            id="tcf-country"
            name="publisherCountryCode"
            searchable
            :model-value="tcf.publisherCountryCode ?? ''"
            :label="t('projects.tcf.country')"
            :description="t('projects.tcf.countryHint')"
            placeholder="projects.tcf.countryPlaceholder"
            empty-text="projects.policy.noRegionMatch"
            :error="fieldError('publisherCountryCode')"
            :disabled="!access.canEdit.value"
            :options="countries"
            @update:model-value="
              (code) => (tcf.publisherCountryCode = (Array.isArray(code) ? code[0] : code) ?? null)
            "
          />

          <dl
            class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-1 border-t border-border pt-4 text-sm"
          >
            <dt class="text-muted">{{ t('projects.tcf.cmpId') }}</dt>
            <dd class="text-primary tabular-nums">{{ form.base.value.cmpId }}</dd>
            <dt class="text-muted">{{ t('projects.tcf.gvl') }}</dt>
            <dd class="text-primary">
              <template v-if="form.base.value.gvlVersion !== null && form.base.value.gvlUpdatedAt">
                {{
                  t('projects.tcf.gvlVersion', {
                    version: form.base.value.gvlVersion,
                    date: date(form.base.value.gvlUpdatedAt),
                  })
                }}
              </template>
              <template v-else>{{ t('projects.tcf.noGvl') }}</template>
            </dd>
          </dl>
        </div>
      </StatPanel>

      <StatPanel :title="t('projects.tcf.services')">
        <div class="grid gap-3">
          <p class="text-sm text-pretty text-muted">{{ t('projects.tcf.servicesHint') }}</p>
          <p
            v-if="tcf.services.length === 0"
            class="text-muted"
          >
            {{ t('projects.tcf.noServices') }}
          </p>
          <div
            v-for="service in tcf.services"
            :key="service.id"
            class="grid items-center gap-x-3 gap-y-1.5 sm:grid-cols-[minmax(0,1fr)_minmax(0,13rem)]"
          >
            <label
              :for="`tcf-service-${service.id}`"
              class="truncate font-medium text-primary"
              >{{ service.name }}</label
            >
            <SelectField
              :id="`tcf-service-${service.id}`"
              :model-value="String(service.tcfVendor ?? NONE)"
              :name="`tcf-service-${service.id}`"
              :disabled="!access.canEdit.value"
              :options="serviceOptions"
              @update:model-value="(value) => setServiceVendor(service.id, value)"
            />
          </div>
          <p
            v-if="fieldError('services')"
            class="text-sm text-destructive"
          >
            {{ fieldError('services') }}
          </p>
        </div>
      </StatPanel>

      <EditorBar
        v-if="access.canEdit.value"
        class="max-lg:hidden"
        :dirty="form.isDirty.value"
        :saving="save.isPending.value"
        :conflicts="form.conflicts.value.length"
        :label="t('projects.tcf.save')"
        @save="submit"
        @reset="form.reset()"
      />
    </div>

    <StatPanel
      :title="t('projects.tcf.vendors')"
      :meta="
        list.data.value
          ? t('projects.tcf.selectedCount', {
              selected: selected.size,
              total: list.data.value.length,
            })
          : undefined
      "
      data-tcf-vendors
    >
      <div class="grid gap-3">
        <p class="text-sm text-pretty text-muted">{{ t('projects.tcf.vendorsHint') }}</p>
        <p
          v-if="form.base.value.gvlVersion === null"
          class="rounded-control border border-warning/30 bg-warning/8 px-3 py-2.5 text-sm text-primary"
        >
          {{ t('projects.tcf.noGvl') }}
        </p>
        <template v-else>
          <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
            <div
              class="flex h-9 min-w-40 flex-1 items-center gap-2 rounded-control bg-input px-3 focus-within:shadow-[inset_0_0_0_1px_var(--color-ring)]"
            >
              <Icon
                name="lucide:search"
                class="shrink-0 text-muted"
                aria-hidden="true"
              />
              <input
                v-model="search"
                type="search"
                data-shortcut-search
                class="h-full min-w-0 flex-1 bg-transparent text-primary outline-none placeholder:text-muted [&::-webkit-search-cancel-button]:hidden"
                :aria-label="t('projects.tcf.search')"
                :placeholder="t('projects.tcf.search')"
              />
            </div>
            <label class="flex items-center gap-2 text-sm text-primary select-none">
              <Switch v-model="selectedOnly" />
              {{ t('projects.tcf.selectedOnly') }}
            </label>
          </div>
          <div
            v-if="list.isPending.value"
            class="grid gap-1.5"
            aria-busy="true"
          >
            <Skeleton
              v-for="row in 6"
              :key="row"
              class="h-9"
            />
          </div>
          <ul
            v-else
            class="-mx-2 grid h-[min(26rem,50dvh)] content-start overflow-y-auto"
          >
            <li
              v-for="vendor in matches.shown"
              :key="vendor.id"
            >
              <label
                class="flex min-h-9 cursor-pointer items-center gap-3 rounded-control px-2 py-1.5 transition-colors duration-100 hover:bg-fill has-focus-visible:bg-fill"
              >
                <Checkbox
                  :model-value="selected.has(vendor.id)"
                  :disabled="!access.canEdit.value"
                  @update:model-value="(on) => toggleVendor(vendor.id, on === true)"
                />
                <span class="min-w-0 flex-1 truncate text-primary">{{ vendor.name }}</span>
                <span class="text-sm text-muted tabular-nums">{{ vendor.id }}</span>
              </label>
            </li>
            <li
              v-if="matches.total === 0"
              class="px-2 py-8 text-center text-muted"
            >
              {{
                selectedOnly && search.trim() === ''
                  ? t('projects.tcf.noVendors')
                  : t('projects.tcf.noMatches')
              }}
            </li>
            <li
              v-if="matches.total > matches.shown.length"
              class="px-2 py-2 text-sm text-muted"
            >
              {{ t('projects.tcf.more', { shown: matches.shown.length, total: matches.total }) }}
            </li>
          </ul>
        </template>
        <p
          v-if="fieldError('vendors')"
          class="text-sm text-destructive"
        >
          {{ fieldError('vendors') }}
        </p>
      </div>
    </StatPanel>

    <EditorBar
      v-if="access.canEdit.value"
      class="lg:hidden"
      :dirty="form.isDirty.value"
      :saving="save.isPending.value"
      :conflicts="form.conflicts.value.length"
      :label="t('projects.tcf.save')"
      @save="submit"
      @reset="form.reset()"
    />
  </form>
</template>
