<script setup lang="ts">
import { browserSupportsWebAuthn, startRegistration, WebAuthnError } from '@simplewebauthn/browser'
import { useQuery, useQueryClient } from '@tanstack/vue-query'
import { toast } from 'vue-sonner'

import { api } from '~/api'
import SettingsSection from '~/components/account/SettingsSection.vue'
import FormField from '~/components/FormField.vue'
import Icon from '~/components/Icon.vue'
import PasswordConfirmDialog from '~/components/PasswordConfirmDialog.vue'
import { Badge } from '~/components/ui/badge'
import { Button } from '~/components/ui/button'
import { Dialog, DialogContent, DialogHeaderCombined } from '~/components/ui/dialog'
import { Skeleton } from '~/components/ui/skeleton'
import { useConfirm } from '~/composables/useConfirm'
import { useFormat } from '~/composables/useFormat'
import { useFormErrors } from '~/composables/useFormErrors'
import { useStepUp } from '~/composables/useStepUp'
import { passkeyCancelled } from '~/lib/passkeys'
import { queryKeys } from '~/lib/query-keys'
import { toastError } from '~/lib/toast-error'
import { useI18n } from '~/plugins/i18n'

/**
 * The account's passkeys. Adding one is three steps in one dialog: a name,
 * the password confirmation the server asks for, then the browser's own
 * prompt. Removing one asks for the password too; renaming does not.
 */
const { t } = useI18n()
const { relative, date } = useFormat()
const { confirm } = useConfirm()
const stepUp = useStepUp()
const errors = useFormErrors()
const queryClient = useQueryClient()

const supported = browserSupportsWebAuthn()

const passkeys = useQuery({
  queryKey: queryKeys.passkeys(),
  queryFn: () => api.auth.passkeys(),
})

const refresh = () => queryClient.invalidateQueries({ queryKey: queryKeys.passkeys() })

const dialogOpen = ref(false)
/** The passkey being renamed; null while adding a new one. */
const renaming = ref<App.Data.PasskeyData | null>(null)
const name = ref('')
const saving = ref(false)

const openAdd = () => {
  renaming.value = null
  name.value = ''
  errors.clear()
  dialogOpen.value = true
}

const openRename = (passkey: App.Data.PasskeyData) => {
  renaming.value = passkey
  name.value = passkey.name
  errors.clear()
  dialogOpen.value = true
}

/** A browser-side failure, in words. The server's own errors carry their message. */
const browserError = (error: unknown): string =>
  error instanceof WebAuthnError && error.code === 'ERROR_AUTHENTICATOR_PREVIOUSLY_REGISTERED'
    ? t('account.security.passkeys.duplicate')
    : t('account.security.passkeys.failed')

const add = async () => {
  const result = await stepUp.run(() => api.auth.passkeyOptions())
  if (!result) return

  let credential
  try {
    credential = await startRegistration({ optionsJSON: result.options })
  } catch (error) {
    if (!passkeyCancelled(error)) errors.setMessage(browserError(error))
    return
  }

  await stepUp.run(() => api.auth.addPasskey(name.value, credential))
  toast.success(t('account.security.passkeys.added'))
  dialogOpen.value = false
}

const rename = async (passkey: App.Data.PasskeyData) => {
  await api.auth.renamePasskey(passkey.id, name.value)
  toast.success(t('account.security.passkeys.renamed'))
  dialogOpen.value = false
}

const submit = async () => {
  saving.value = true
  errors.clear()
  try {
    await (renaming.value ? rename(renaming.value) : add())
    await refresh()
  } catch (error) {
    errors.capture(error)
  } finally {
    saving.value = false
  }
}

const remove = async (passkey: App.Data.PasskeyData) => {
  const confirmed = await confirm({
    title: t('account.security.passkeys.removeTitle'),
    message: t('account.security.passkeys.removeConfirm', { name: passkey.name }),
    confirmLabel: t('actions.remove'),
    variant: 'destructive',
  })
  if (!confirmed) return

  try {
    await stepUp.run(() => api.auth.removePasskey(passkey.id))
    await refresh()
    toast.success(t('account.security.passkeys.removed'))
  } catch (error) {
    toastError(t, 'account.security.passkeys.error', error)
  }
}
</script>

<template>
  <SettingsSection
    id="passkeys"
    :title="t('account.security.passkeys.title')"
    :description="t('account.security.passkeys.description')"
  >
    <div
      v-if="passkeys.isPending.value"
      class="grid gap-2"
    >
      <Skeleton class="h-14 rounded-panel" />
    </div>

    <p
      v-else-if="(passkeys.data.value ?? []).length === 0"
      class="rounded-panel border border-dashed border-border py-8 text-center text-sm text-muted"
    >
      {{
        supported
          ? t('account.security.passkeys.empty')
          : t('account.security.passkeys.unsupported')
      }}
    </p>

    <ul
      v-else
      class="divide-y divide-border overflow-hidden rounded-panel border border-panel-border bg-panel"
    >
      <li
        v-for="passkey in passkeys.data.value ?? []"
        :key="passkey.id"
        class="flex items-center justify-between gap-3 px-4 py-3"
      >
        <div class="flex min-w-0 items-center gap-3">
          <span
            class="grid size-9 shrink-0 place-items-center rounded-lg bg-secondary text-primary"
          >
            <Icon
              name="lucide:fingerprint"
              size="18"
              aria-hidden="true"
            />
          </span>
          <div class="min-w-0">
            <div class="flex items-center gap-2 text-sm font-medium text-primary">
              <span class="truncate">{{ passkey.name }}</span>
              <Badge
                v-if="passkey.synced"
                variant="secondary"
                size="xs"
              >
                {{ t('account.security.passkeys.synced') }}
              </Badge>
            </div>
            <div class="truncate text-xs text-muted">
              <template v-if="passkey.authenticator">{{ passkey.authenticator }} · </template>
              {{ t('account.security.passkeys.addedOn', { date: date(passkey.createdAt) }) }}
              ·
              {{
                passkey.lastUsedAt
                  ? t('account.security.passkeys.lastUsed', { when: relative(passkey.lastUsedAt) })
                  : t('account.security.passkeys.neverUsed')
              }}
            </div>
          </div>
        </div>
        <div class="flex shrink-0 gap-1">
          <Button
            variant="ghost"
            size="icon"
            :aria-label="t('account.security.passkeys.renameNamed', { name: passkey.name })"
            @click="openRename(passkey)"
          >
            <Icon name="lucide:pencil" />
          </Button>
          <Button
            variant="ghost"
            size="icon"
            class="text-destructive-foreground"
            :aria-label="t('account.security.passkeys.removeNamed', { name: passkey.name })"
            @click="remove(passkey)"
          >
            <Icon name="lucide:trash-2" />
          </Button>
        </div>
      </li>
    </ul>

    <template #footer>
      <Button
        size="sm"
        :disabled="!supported"
        @click="openAdd"
      >
        <Icon name="lucide:plus" />
        {{ t('account.security.passkeys.add') }}
      </Button>
    </template>

    <Dialog v-model:open="dialogOpen">
      <DialogContent class="max-w-md">
        <DialogHeaderCombined
          :title="
            renaming
              ? t('account.security.passkeys.renameTitle')
              : t('account.security.passkeys.add')
          "
          :description="renaming ? undefined : t('account.security.passkeys.addDescription')"
        />
        <form
          class="grid gap-4"
          @submit.prevent="submit"
        >
          <FormField
            id="passkey-name"
            v-model="name"
            :label="t('account.security.passkeys.name')"
            :description="renaming ? undefined : t('account.security.passkeys.nameHint')"
            :error="errors.fields.value.name"
            required
            autofocus
          />

          <p
            v-if="errors.message.value || errors.fields.value.credential"
            class="text-sm text-destructive"
          >
            {{ errors.message.value ?? errors.fields.value.credential }}
          </p>

          <div class="flex justify-end gap-2">
            <Button
              type="button"
              variant="ghost"
              @click="dialogOpen = false"
            >
              {{ t('actions.cancel') }}
            </Button>
            <Button
              variant="primary"
              type="submit"
              :loading="saving"
              :disabled="!name.trim()"
            >
              {{ renaming ? t('actions.save') : t('account.actions.continue') }}
            </Button>
          </div>
        </form>
      </DialogContent>
    </Dialog>

    <PasswordConfirmDialog
      v-model:open="stepUp.confirmOpen.value"
      @confirmed="stepUp.onConfirmed"
    />
  </SettingsSection>
</template>
