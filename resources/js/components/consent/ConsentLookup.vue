<script setup lang="ts">
import FormField from '~/components/FormField.vue'
import Icon from '~/components/Icon.vue'
import { Badge } from '~/components/ui/badge'
import { Button } from '~/components/ui/button'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '~/components/ui/table'
import TableEmptyRow from '~/components/ui/TableEmptyRow.vue'
import TableLoadingRow from '~/components/ui/TableLoadingRow.vue'
import { useAuth } from '~/composables/useAuth'
import { useFormat } from '~/composables/useFormat'
import { useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * Finds every record of the consent ID a visitor quoted, oldest first. A
 * client's person searches their own client's projects.
 */
const { t, te } = useI18n()
const { dateTime } = useFormat()
const auth = useAuth()

const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i

const input = ref('')
const searched = ref<string | null>(null)
const invalid = ref(false)

const lookup = useReactiveQuery(
  'consentRecords.lookup',
  () => ({
    consentId: searched.value ?? '',
    clientId: auth.me.value?.client?.id ?? null,
  }),
  { enabled: () => searched.value !== null, list: true }
)
const rows = computed(() => lookup.data.value ?? [])

const submit = () => {
  const id = input.value.trim().toLowerCase()
  invalid.value = !UUID.test(id)
  searched.value = invalid.value ? null : id
}

const category = (key: string) =>
  te(`projects.categories.${key}`) ? t(`projects.categories.${key}`) : key
/** Categories by name, then the services accepted on their own by key, as the record stores them. */
const list = (keys: string[], services: string[] = []) =>
  [...keys.map(category), ...services].join(', ') || '–'
</script>

<template>
  <div class="grid gap-4">
    <form
      class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-end"
      @submit.prevent="submit"
    >
      <FormField
        id="consent-lookup"
        v-model="input"
        :label="t('consent.lookup.field')"
        :error="invalid ? t('consent.lookup.invalid') : undefined"
        autocomplete="off"
      />
      <Button type="submit">
        <Icon name="lucide:search" />
        {{ t('consent.lookup.submit') }}
      </Button>
    </form>

    <Table
      v-if="searched !== null"
      :label="t('consent.lookup.results')"
    >
      <TableHeader>
        <TableRow>
          <TableHead>{{ t('consent.fields.recordedAt') }}</TableHead>
          <TableHead>{{ t('consent.fields.project') }}</TableHead>
          <TableHead>{{ t('consent.fields.accepted') }}</TableHead>
          <TableHead>{{ t('consent.fields.rejected') }}</TableHead>
          <TableHead>{{ t('consent.fields.mode') }}</TableHead>
          <TableHead>{{ t('consent.fields.network') }}</TableHead>
        </TableRow>
      </TableHeader>
      <TableBody>
        <TableLoadingRow
          v-if="lookup.isPending.value"
          :colspan="6"
          :rows="2"
        />
        <TableEmptyRow
          v-else-if="rows.length === 0"
          :colspan="6"
          :label="t('consent.lookup.empty')"
        />
        <TableRow
          v-for="record in rows"
          :key="record.id"
        >
          <TableCell class="font-medium text-primary tabular-nums">
            {{ dateTime(record.recordedAt) }}
          </TableCell>
          <TableCell :label="t('consent.fields.project')">
            {{ record.projectName }}
            <Badge
              v-if="record.test"
              variant="info"
              size="sm"
            >
              {{ t('consent.records.test') }}
            </Badge>
            <span class="text-muted">
              · {{ t('consent.lookup.version', { version: record.configVersion }) }}
            </span>
          </TableCell>
          <TableCell :label="t('consent.fields.accepted')">{{
            list(record.accepted, record.services)
          }}</TableCell>
          <TableCell
            :label="t('consent.fields.rejected')"
            class="text-muted"
          >
            {{ list(record.rejected) }}
          </TableCell>
          <TableCell
            :label="t('consent.fields.mode')"
            class="text-muted"
          >
            {{ t(`consent.modes.${record.mode}`) }}
            <template v-if="record.region"> · {{ record.region }}</template>
            <template v-if="record.gpc"> · GPC</template>
          </TableCell>
          <TableCell
            :label="t('consent.fields.network')"
            class="text-muted tabular-nums"
          >
            {{ record.ip ?? '–' }} · {{ record.browser }}
          </TableCell>
        </TableRow>
      </TableBody>
    </Table>
  </div>
</template>
