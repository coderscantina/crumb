<script setup lang="ts">
import SettingsSection from '~/components/account/SettingsSection.vue'
import ConsentExport from '~/components/consent/ConsentExport.vue'
import ConsentLookup from '~/components/consent/ConsentLookup.vue'
import ConsentRecordsList from '~/components/consent/ConsentRecordsList.vue'
import RetentionSettings from '~/components/consent/RetentionSettings.vue'
import { SelectField } from '~/components/ui/form'
import { useAuth } from '~/composables/useAuth'
import { usePageMeta } from '~/composables/usePageMeta'
import { hasAbilityRequirement } from '~/lib/access-control'
import { useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * The team's consent records: browse a project's latest records, find what
 * one visitor chose, export a client's records as proof, and how long they
 * are kept. A project's own
 * numbers and export are on its consent tab.
 */
const { t } = useI18n()
const auth = useAuth()

const ownClient = computed(() => auth.me.value?.client ?? null)

usePageMeta(() => ({
  title: t('consent.title'),
  description: t(ownClient.value ? 'consent.descriptionClient' : 'consent.description'),
}))
const seesClients = computed(() => hasAbilityRequirement(auth.me.value, 'clients.view'))
const clients = useReactiveQuery('clients.list', undefined, {
  list: true,
  enabled: () => ownClient.value === null && seesClients.value,
})

const clientId = ref<string | null>(null)
watch(
  () => clients.data.value,
  (list) => {
    if (clientId.value === null && list?.length) clientId.value = list[0]?.id ?? null
  },
  { immediate: true }
)

const scope = computed(() => {
  const id = ownClient.value?.id ?? clientId.value
  return id ? { clientId: id } : null
})
</script>

<template>
  <div class="divide-y divide-border">
    <div class="pb-8">
      <ConsentRecordsList />
    </div>

    <SettingsSection
      id="lookup"
      :title="t('consent.lookup.title')"
      :description="t('consent.lookup.description')"
    >
      <ConsentLookup />
    </SettingsSection>

    <SettingsSection
      id="export"
      :title="t('consent.export.title')"
      :description="t('consent.export.description')"
    >
      <SelectField
        v-if="ownClient === null"
        id="consent-export-client"
        v-model="clientId"
        name="clientId"
        :label="t('consent.export.client')"
        :options="
          (clients.data.value ?? []).map((client) => ({ value: client.id, label: client.name }))
        "
        :empty-text="t('consent.export.noClients')"
        class="sm:max-w-sm"
      />
      <ConsentExport
        :scope="scope"
        id-prefix="consent-export"
      />
    </SettingsSection>

    <SettingsSection
      id="retention"
      :title="t('consent.retention.title')"
      :description="t('consent.retention.description')"
    >
      <RetentionSettings />
    </SettingsSection>
  </div>
</template>
