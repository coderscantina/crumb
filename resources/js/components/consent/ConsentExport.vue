<script setup lang="ts">
import { api } from '~/api'
import type { ConsentExportScope } from '~/api/resources/consent-records'
import FormField from '~/components/FormField.vue'
import { type ExportFormat, TableExport } from '~/components/ui/data-table'
import { useI18n } from '~/plugins/i18n'

/**
 * A project's or a client's consent records as CSV or PDF, for all time or
 * a range of days. Days are UTC, as the records are.
 */
const props = defineProps<{
  scope: { projectId: string } | { clientId: string } | null
  idPrefix: string
}>()

const { t } = useI18n()
const from = ref('')
const to = ref('')

const download = (format: ExportFormat) => {
  if (props.scope === null) return Promise.reject(new Error(t('consent.export.noScope')))
  const scope: ConsentExportScope = { ...props.scope, from: from.value, to: to.value }
  return api.consentRecords.export(scope, format)
}
</script>

<template>
  <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] sm:items-end">
    <FormField
      :id="`${idPrefix}-from`"
      v-model="from"
      type="date"
      :label="t('consent.export.from')"
    />
    <FormField
      :id="`${idPrefix}-to`"
      v-model="to"
      type="date"
      :label="t('consent.export.to')"
    />
    <TableExport
      :download="download"
      :disabled="scope === null"
      labelled
    />
  </div>
</template>
