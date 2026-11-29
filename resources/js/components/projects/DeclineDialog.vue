<script setup lang="ts">
import { ValidationError } from '@kit/reactive-vue'

import { Button } from '~/components/ui/button'
import { Dialog, DialogContent, DialogHeaderCombined } from '~/components/ui/dialog'
import { Label } from '~/components/ui/label'
import { Textarea } from '~/components/ui/textarea'
import { useReactiveMutation } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/** Declines a waiting publish, with a reason for the agency if the client gives one. */
const props = defineProps<{ publicationId: string }>()
const open = defineModel<boolean>('open', { default: false })

const { t } = useI18n()

const reason = ref('')
/** The request on screen when the dialog opened, so a newer one is never declined unseen. */
let target = ''
const reject = useReactiveMutation('projects.reject', {
  onSuccess: () => {
    open.value = false
  },
})

watch(open, (value) => {
  if (!value) return
  target = props.publicationId
  reason.value = ''
  reject.reset()
})

const error = computed(() =>
  reject.error.value instanceof ValidationError ? reject.error.value.first('reason') : undefined
)

const decline = () => {
  if (reject.isPending.value) return
  reject.mutate({ id: target, reason: reason.value.trim() || null })
}
</script>

<template>
  <Dialog v-model:open="open">
    <DialogContent
      class="max-w-lg"
      submit-shortcut
      @submit="decline"
    >
      <DialogHeaderCombined
        :title="t('projects.status.approve.declineTitle')"
        :description="t('projects.status.approve.declineConfirm')"
      />
      <form
        class="grid gap-4"
        @submit.prevent="decline"
      >
        <div class="grid gap-1.5">
          <Label for="decline-reason">{{ t('projects.status.approve.reasonLabel') }}</Label>
          <Textarea
            id="decline-reason"
            v-model="reason"
            rows="4"
            maxlength="1000"
            aria-describedby="decline-reason-hint"
            :aria-invalid="error !== undefined"
          />
          <p
            v-if="error"
            class="text-sm text-destructive"
            role="alert"
          >
            {{ error }}
          </p>
          <p
            id="decline-reason-hint"
            class="text-sm text-muted"
          >
            {{ t('projects.status.approve.reasonHint') }}
          </p>
        </div>
        <div class="flex flex-wrap justify-end gap-2">
          <Button
            type="button"
            variant="ghost"
            @click="open = false"
          >
            {{ t('actions.cancel') }}
          </Button>
          <Button
            type="submit"
            variant="destructive"
            :loading="reject.isPending.value"
          >
            {{ t('projects.publish.reject') }}
          </Button>
        </div>
      </form>
    </DialogContent>
  </Dialog>
</template>
