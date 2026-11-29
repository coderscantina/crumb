<script setup lang="ts">
import { type ConflictError, ValidationError } from '@kit/reactive-vue'

import EditorBar from '~/components/projects/EditorBar.vue'
import SectionError from '~/components/projects/SectionError.vue'
import TcfPickList, { type PickItem } from '~/components/projects/TcfPickList.vue'
import TcfRestrictions from '~/components/projects/TcfRestrictions.vue'
import TcfStatus from '~/components/projects/TcfStatus.vue'
import StatPanel from '~/components/stats/StatPanel.vue'
import { Alert } from '~/components/ui/alert'
import { EmptyState } from '~/components/ui/empty-state'
import { ComboboxField, SelectField } from '~/components/ui/form'
import { Skeleton } from '~/components/ui/skeleton'
import { Switch } from '~/components/ui/switch'
import { useProjectAccess } from '~/composables/useProjectAccess'
import { useUnsavedChanges } from '~/composables/useUnsavedChanges'
import { projectRoute } from '~/lib/project-routes'
import { useReactiveForm, useReactiveMutation, useReactiveQuery } from '~/lib/reactive'
import { countryOptions } from '~/lib/regions'
import { sameJson } from '~/lib/same-json'
import { useI18n } from '~/plugins/i18n'

/**
 * IAB TCF for one project (decisions 0007 and 0023): whether the banner
 * runs TCF, the vendors of the Global Vendor List the publisher works with,
 * the publisher's country, publisher restrictions, Google's ad tech
 * providers, the way back to the settings, and which vendor each service
 * belongs to. Nothing is picked for the agency: suggestions lead the vendor
 * list unticked. TCF only reaches the published banner when the
 * installation has a CMP ID; without one this section only says so.
 */
const props = defineProps<{ project: App.Data.ProjectData }>()

const { t, locale } = useI18n()
const access = useProjectAccess(() => props.project)

const NONE = 'none'

const data = useReactiveQuery('tcfSettings.show', () => ({ projectId: props.project.id }))
const list = useReactiveQuery('tcfSettings.vendors')
const suggestions = useReactiveQuery('tcfSettings.suggestions', () => ({
  projectId: props.project.id,
}))
const atps = useReactiveQuery('tcfSettings.atps')

const form = useReactiveForm(() => data.data.value, {
  fields: [
    'enabled',
    'vendors',
    'publisherCountryCode',
    'services',
    'atps',
    'requireConsentPurposes',
    'resurfaceLink',
  ],
  identity: (row) => row.projectId,
  equals: sameJson,
})
const tcf = form.fields

const names = computed(
  () => new Map((list.data.value ?? []).map((vendor) => [vendor.id, vendor.name]))
)
const selected = computed(() => new Set(tcf.vendors ?? []))

/** The whole list, the project's suggestions first with what they are suggested for. */
const vendorItems = computed<PickItem[]>(() => {
  const suggested = new Map((suggestions.data.value ?? []).map((item) => [item.id, item]))
  const serviceNames = new Map((tcf.services ?? []).map((service) => [service.key, service.name]))
  const all = list.data.value ?? []
  return [
    ...all
      .filter((vendor) => suggested.has(vendor.id))
      .map((vendor) => {
        const keys = suggested.get(vendor.id)?.services ?? []
        return {
          ...vendor,
          note:
            keys.length > 0
              ? t('projects.tcf.suggestedFor', {
                  services: keys.map((key) => serviceNames.get(key) ?? key).join(', '),
                })
              : t('projects.tcf.suggested'),
        }
      }),
    ...all.filter((vendor) => !suggested.has(vendor.id)),
  ]
})

const atpItems = computed<PickItem[]>(() =>
  (atps.data.value ?? []).map((atp) => ({ id: atp.id, name: atp.name, href: atp.privacyUrl }))
)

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
    // A service linked to a vendor that is not selected keeps its link: the
    // server leaves out services the request does not name.
    services: tcf.services
      .filter((service) => service.tcfVendor === null || selected.value.has(service.tcfVendor))
      .map(({ id, tcfVendor }) => ({ id, tcfVendor })),
    atps: tcf.atps,
    requireConsentPurposes: tcf.requireConsentPurposes,
    resurfaceLink: tcf.resurfaceLink,
  })
}

const countries = computed(() => countryOptions(locale.value))
const serviceOptions = (service: App.Data.TcfServiceData) => {
  const linked = service.tcfVendor
  const name = (id: number) => names.value.get(id) ?? `#${id}`
  return [
    { value: NONE, label: t('projects.tcf.noVendor') },
    ...(tcf.vendors ?? []).map((id) => ({ value: String(id), label: name(id) })),
    ...(linked !== null && !selected.value.has(linked)
      ? [
          {
            value: String(linked),
            label: t('projects.tcf.notSelected', { vendor: name(linked) }),
          },
        ]
      : []),
  ]
}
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

          <label
            v-if="project.settingsButton === null"
            class="flex cursor-pointer items-start justify-between gap-4 rounded-control px-3 py-3 shadow-[inset_0_0_0_1px_var(--color-border)]"
            data-tcf-resurface
          >
            <span class="grid gap-0.5">
              <span class="font-medium text-primary">{{ t('projects.tcf.resurface') }}</span>
              <span class="text-sm text-pretty text-muted">
                {{ t('projects.tcf.resurfaceHint') }}
                <RouterLink
                  :to="projectRoute(project.id, 'theme')"
                  class="font-medium text-primary underline underline-offset-4"
                  >{{ t('projects.tcf.resurfaceTheme') }}</RouterLink
                >
              </span>
            </span>
            <Switch
              v-model="tcf.resurfaceLink"
              class="mt-1"
              :disabled="!access.canEdit.value"
            />
          </label>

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
        </div>
      </StatPanel>

      <TcfStatus :settings="form.base.value" />

      <TcfRestrictions
        v-model="tcf.requireConsentPurposes"
        :disabled="!access.canEdit.value"
      />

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
            :data-tcf-service="service.key"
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
              :options="serviceOptions(service)"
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

    <div class="grid content-start gap-3">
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
          <Alert
            v-if="form.base.value.gvlVersion === null"
            color="warning"
            icon="lucide:triangle-alert"
            class="text-primary"
          >
            {{ t('projects.tcf.noGvl') }}
          </Alert>
          <template v-else>
            <Alert
              v-if="selected.size > form.base.value.vendorWarningAt"
              color="warning"
              icon="lucide:triangle-alert"
              class="text-primary"
              data-tcf-vendor-warning
            >
              {{
                t('projects.tcf.tooManyVendors', {
                  count: selected.size,
                  limit: form.base.value.vendorWarningAt,
                })
              }}
            </Alert>
            <TcfPickList
              v-model="tcf.vendors"
              :items="vendorItems"
              :loading="list.isPending.value"
              :disabled="!access.canEdit.value"
              :search-label="t('projects.tcf.search')"
            />
          </template>
          <p
            v-if="fieldError('vendors')"
            class="text-sm text-destructive"
          >
            {{ fieldError('vendors') }}
          </p>
        </div>
      </StatPanel>

      <StatPanel
        :title="t('projects.tcf.atps.title')"
        :meta="
          atps.data.value && atps.data.value.length > 0
            ? t('projects.tcf.selectedCount', {
                selected: tcf.atps.length,
                total: atps.data.value.length,
              })
            : undefined
        "
        data-tcf-atps
      >
        <div class="grid gap-3">
          <p class="text-sm text-pretty text-muted">{{ t('projects.tcf.atps.hint') }}</p>
          <p
            v-if="!atps.isPending.value && atpItems.length === 0"
            class="text-muted"
          >
            {{ t('projects.tcf.atps.none') }}
          </p>
          <TcfPickList
            v-else
            v-model="tcf.atps"
            :items="atpItems"
            :loading="atps.isPending.value"
            :disabled="!access.canEdit.value"
            :search-label="t('projects.tcf.atps.search')"
            :link-label="t('projects.tcf.atps.privacy')"
          />
          <p
            v-if="fieldError('atps')"
            class="text-sm text-destructive"
          >
            {{ fieldError('atps') }}
          </p>
        </div>
      </StatPanel>
    </div>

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
