<script setup lang="ts">
import { ValidationError } from '@kit/reactive-vue'

import { Button } from '~/components/ui/button'
import { Dialog, DialogContent, DialogHeaderCombined } from '~/components/ui/dialog'
import { Label } from '~/components/ui/label'
import { Textarea } from '~/components/ui/textarea'
import { lines } from '~/lib/lines'
import { useReactiveMutation } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/** Where scans of a project start. Empty goes back to each domain's home page. */
const props = defineProps<{ project: App.Data.ProjectData; overview: App.Data.ScanOverviewData }>()
const open = defineModel<boolean>('open', { default: false })

const { t } = useI18n()
const text = ref('')

watch(open, (value) => {
  if (value) text.value = props.overview.startUrls.join('\n')
})

const update = useReactiveMutation('scans.updateSettings', {
  onSuccess: () => {
    open.value = false
  },
})

const error = computed(() => {
  const failure = update.error.value
  if (!(failure instanceof ValidationError)) return undefined
  return Object.values(failure.errors)[0]?.[0]
})

const save = () =>
  update.mutate({
    projectId: props.project.id,
    startUrls: lines(text.value),
    weekly: props.overview.weekly,
  })
</script>

<template>
  <Dialog v-model:open="open">
    <DialogContent class="max-w-lg">
      <DialogHeaderCombined
        :title="t('scans.startUrls')"
        :description="t('scans.startUrlsDescription')"
      />
      <form
        class="grid gap-4"
        @submit.prevent="save"
      >
        <div class="grid gap-1.5">
          <Label for="scan-start-urls">{{ t('scans.startUrls') }}</Label>
          <Textarea
            id="scan-start-urls"
            v-model="text"
            :rows="4"
            :placeholder="overview.defaultStartUrls.join('\n')"
            :aria-invalid="error ? 'true' : undefined"
          />
          <p
            v-if="error"
            class="text-sm text-destructive-foreground"
          >
            {{ error }}
          </p>
        </div>
        <div class="flex justify-end gap-2">
          <Button
            type="button"
            variant="ghost"
            @click="open = false"
          >
            {{ t('actions.cancel') }}
          </Button>
          <Button
            variant="primary"
            type="submit"
            :loading="update.isPending.value"
          >
            {{ t('actions.save') }}
          </Button>
        </div>
      </form>
    </DialogContent>
  </Dialog>
</template>
