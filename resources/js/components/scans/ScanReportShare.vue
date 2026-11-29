<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import { Button } from '~/components/ui/button'
import { Dialog, DialogContent, DialogHeaderCombined } from '~/components/ui/dialog'
import { InputField } from '~/components/ui/form'
import { useFormat } from '~/composables/useFormat'
import { useReactiveMutation } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * A link to one finished scan's report to send a client. Each click asks
 * for a fresh signed link, which opens without signing in until it expires.
 */
const props = defineProps<{ scanId: string }>()

const { t } = useI18n()
const { date } = useFormat()

const open = ref(false)
const link = ref<App.Data.ScanReportLinkData | null>(null)
const share = useReactiveMutation('scans.shareReport', {
  onSuccess: (result) => {
    link.value = result
    open.value = true
  },
})
</script>

<template>
  <Button
    :loading="share.isPending.value"
    data-share-report
    @click="share.mutate({ scanId: props.scanId })"
  >
    <Icon name="lucide:share-2" />
    {{ t('scans.report.share') }}
  </Button>

  <Dialog v-model:open="open">
    <DialogContent class="max-w-lg">
      <DialogHeaderCombined
        :title="t('scans.report.shareTitle')"
        :description="
          link ? t('scans.report.shareDescription', { date: date(link.expiresAt) }) : undefined
        "
      />
      <div
        v-if="link"
        class="grid gap-4"
      >
        <InputField
          id="scan-report-link"
          name="link"
          :label="t('scans.report.link')"
          :model-value="link.url"
          :actions="['copy']"
          readonly
          data-report-link
        />
        <div class="flex justify-end gap-2">
          <Button
            as-child
            variant="default"
          >
            <a
              :href="link.url"
              target="_blank"
              rel="noopener"
            >
              <Icon name="lucide:external-link" />
              {{ t('scans.report.open') }}
            </a>
          </Button>
          <Button
            variant="primary"
            @click="open = false"
          >
            {{ t('scans.report.done') }}
          </Button>
        </div>
      </div>
    </DialogContent>
  </Dialog>
</template>
