<script setup lang="ts">
import { useQuery } from '@tanstack/vue-query'

import { api } from '~/api'
import { Badge } from '~/components/ui/badge'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '~/components/ui/table'
import TableLoadingRow from '~/components/ui/TableLoadingRow.vue'
import { usePageMeta } from '~/composables/usePageMeta'
import { queryKeys } from '~/lib/query-keys'
import { useI18n } from '~/plugins/i18n'

/**
 * Where each of the 24 shipped locales stands: the two sources, and for
 * every translation how many texts are AI drafts, checked or stale. A
 * translation's row opens its editor.
 */
const { t } = useI18n()

usePageMeta(() => ({ title: t('translations.title'), description: t('translations.description') }))

const locales = useQuery({
  queryKey: queryKeys.translations(),
  queryFn: () => api.translations.index(),
})
</script>

<template>
  <Table :label="t('translations.title')">
    <TableHeader>
      <TableRow>
        <TableHead>{{ t('translations.language') }}</TableHead>
        <TableHead>{{ t('translations.state') }}</TableHead>
        <TableHead>{{ t('translations.review') }}</TableHead>
      </TableRow>
    </TableHeader>
    <TableBody>
      <TableLoadingRow
        v-if="locales.isPending.value"
        :colspan="3"
        :rows="6"
      />
      <TableRow
        v-for="locale in locales.data.value ?? []"
        :key="locale.locale"
        :class="locale.source ? undefined : 'cursor-pointer hover:bg-fill/60'"
        @click="
          locale.source || $router.push({ name: 'translation', params: { locale: locale.locale } })
        "
      >
        <TableCell>
          <span
            v-if="locale.source"
            class="font-medium text-primary"
          >
            {{ t(`projects.locales.${locale.locale}`) }}
          </span>
          <RouterLink
            v-else
            :to="{ name: 'translation', params: { locale: locale.locale } }"
            class="font-medium text-primary hover:underline"
            @click.stop
          >
            {{ t(`projects.locales.${locale.locale}`) }}
          </RouterLink>
          <span class="ml-2 text-muted">{{ locale.locale }}</span>
        </TableCell>
        <TableCell :label="t('translations.state')">
          <div class="flex flex-wrap gap-1.5">
            <Badge
              v-if="locale.source"
              size="sm"
            >
              {{ t('translations.source') }}
            </Badge>
            <template v-else>
              <Badge
                v-if="locale.stale > 0"
                variant="warning"
                size="sm"
              >
                {{ t('translations.staleCount', { count: locale.stale }) }}
              </Badge>
              <Badge
                v-if="locale.drafts > 0"
                variant="ai"
                size="sm"
              >
                {{ t('translations.drafts', { count: locale.drafts }) }}
              </Badge>
              <Badge
                v-if="locale.checked === locale.texts"
                variant="success"
                size="sm"
              >
                {{ t('translations.allChecked') }}
              </Badge>
              <Badge
                v-else-if="locale.checked > 0"
                variant="success"
                size="sm"
              >
                {{ t('translations.checkedCount', { count: locale.checked }) }}
              </Badge>
            </template>
          </div>
        </TableCell>
        <TableCell
          :label="t('translations.review')"
          class="text-muted"
        >
          {{ locale.reviewed ? t('translations.reviewed') : t('translations.notReviewed') }}
        </TableCell>
      </TableRow>
    </TableBody>
  </Table>
</template>
