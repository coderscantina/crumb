<script setup lang="ts">
import { ValidationError } from '@kit/reactive-vue'

import FormField from '~/components/FormField.vue'
import { Button } from '~/components/ui/button'
import { Dialog, DialogContent, DialogHeaderCombined } from '~/components/ui/dialog'
import { useReactiveMutation } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/** Invites someone as one of the client's people: they see this client's projects only. */
const props = defineProps<{ client: App.Data.ClientData | null }>()
const open = defineModel<boolean>('open', { default: false })

const { t } = useI18n()
const email = ref('')

watch(open, (value) => {
  if (value) email.value = ''
})

const invite = useReactiveMutation('clients.invite', {
  onSuccess: () => {
    open.value = false
  },
})

const error = computed(() =>
  invite.error.value instanceof ValidationError ? invite.error.value.first('email') : undefined
)

const send = () => {
  if (props.client) invite.mutate({ clientId: props.client.id, email: email.value })
}
</script>

<template>
  <Dialog v-model:open="open">
    <DialogContent class="max-w-md">
      <DialogHeaderCombined
        :title="t('clients.inviteTitle', { client: client?.name ?? '' })"
        :description="client ? t(`clients.rightsHint.${client.rights}`) : undefined"
      />
      <form
        class="grid gap-4"
        @submit.prevent="send"
      >
        <FormField
          id="client-invite-email"
          v-model="email"
          type="email"
          :label="t('clients.fields.email')"
          :error="error"
          required
          autofocus
        />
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
            :loading="invite.isPending.value"
            :disabled="!email"
          >
            {{ t('clients.sendInvite') }}
          </Button>
        </div>
      </form>
    </DialogContent>
  </Dialog>
</template>
