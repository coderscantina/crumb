<script setup lang="ts">
import { type ConflictError, ValidationError } from '@kit/reactive-vue'
import { toast } from 'vue-sonner'

import { api } from '~/api'
import ClientRightsField from '~/components/clients/ClientRightsField.vue'
import FormField from '~/components/FormField.vue'
import Icon from '~/components/Icon.vue'
import PasswordConfirmDialog from '~/components/PasswordConfirmDialog.vue'
import { UserAvatar } from '~/components/ui/avatar'
import { Button } from '~/components/ui/button'
import { Sheet, SheetContent, SheetHeaderCombined } from '~/components/ui/sheet'
import { SimpleTooltip } from '~/components/ui/tooltip'
import { useAuth } from '~/composables/useAuth'
import { useConfirm } from '~/composables/useConfirm'
import { useFormat } from '~/composables/useFormat'
import { useScope } from '~/composables/useScope'
import { useStepUp } from '~/composables/useStepUp'
import { hasAbilityRequirement } from '~/lib/access-control'
import { useReactiveMutation } from '~/lib/reactive'
import { toastError } from '~/lib/toast-error'
import { useI18n } from '~/plugins/i18n'

/**
 * One client, opened from its row: its name and what its people may do, the
 * people who can sign in for it and the invitations still open, its
 * projects, and removing it. Everything about a client's people is done
 * here; the Users page lists them but sends you back to this panel.
 */
const props = defineProps<{ client: App.Data.ClientData | null }>()
const open = defineModel<boolean>('open', { default: false })

const { t } = useI18n()
const auth = useAuth()
const scope = useScope()
const stepUp = useStepUp()
const { confirm } = useConfirm()
const { relative } = useFormat()

const can = (ability: string) => hasAbilityRequirement(auth.me.value, ability)
const manages = computed(() => can('clients.manage'))

// The row the panel was opened for stays on screen while it slides out.
const shown = ref<App.Data.ClientData | null>(null)
watch(
  () => props.client,
  (client) => {
    if (client) shown.value = client
  },
  { immediate: true }
)

const name = ref('')
const rights = ref<App.Enums.ClientRights>('read-only')
const version = ref(1)

const fill = (client: App.Data.ClientData) => {
  name.value = client.name
  rights.value = client.rights
  version.value = client.version
}

// A colleague's save lands in fields this person has not changed.
watch(
  shown,
  (client, previous) => {
    if (!client) return
    const untouched =
      !previous ||
      previous.id !== client.id ||
      (name.value === previous.name && rights.value === previous.rights)
    if (untouched) fill(client)
    else version.value = client.version
  },
  { immediate: true }
)

const dirty = computed(
  () =>
    shown.value !== null &&
    (name.value.trim() !== shown.value.name || rights.value !== shown.value.rights)
)

const update = useReactiveMutation('clients.update', {
  onSuccess: (client) => {
    fill(client)
    toast.success(t('clients.saved'))
  },
  onConflict: (error: ConflictError<App.Data.ClientData>) => fill(error.current),
})
const nameError = computed(() =>
  update.error.value instanceof ValidationError ? update.error.value.first('name') : undefined
)

const save = () => {
  if (!shown.value) return
  update.mutate({
    id: shown.value.id,
    version: version.value,
    name: name.value.trim(),
    rights: rights.value,
  })
}

const email = ref('')
const invite = useReactiveMutation('clients.invite', {
  onSuccess: (sent) => {
    email.value = ''
    toast.success(t('users.invites.sent', { email: sent.email }))
  },
})
const inviteError = computed(() =>
  invite.error.value instanceof ValidationError ? invite.error.value.first('email') : undefined
)

const sendInvite = () => {
  if (shown.value && email.value) invite.mutate({ clientId: shown.value.id, email: email.value })
}

watch(open, (value) => {
  if (!value) return
  email.value = ''
  invite.reset()
  update.reset()
  if (shown.value) fill(shown.value)
})

const resend = async (pending: App.Data.ClientInviteData) => {
  try {
    await api.invites.resend(pending.id)
    toast.success(t('users.invites.resent', { email: pending.email }))
  } catch (error) {
    toastError(t, 'users.invites.error', error)
  }
}

const revoke = async (pending: App.Data.ClientInviteData) => {
  const confirmed = await confirm({
    title: t('users.invites.revokeTitle'),
    message: t('users.invites.revokeConfirm', { email: pending.email }),
    confirmLabel: t('actions.revoke'),
    variant: 'destructive',
  })
  if (!confirmed) return

  try {
    await api.invites.destroy(pending.id)
    toast.success(t('users.invites.revoked'))
  } catch (error) {
    toastError(t, 'users.invites.error', error)
  }
}

const removePerson = async (person: App.Data.ClientPersonData) => {
  const confirmed = await confirm({
    title: t('users.removeTitle'),
    message: t('users.removeConfirm', { name: person.name }),
    confirmLabel: t('actions.remove'),
    variant: 'destructive',
  })
  if (!confirmed) return

  try {
    await stepUp.run(() => api.users.destroy(person.id))
    toast.success(t('users.removed'))
  } catch (error) {
    toastError(t, 'users.error', error)
  }
}

const remove = useReactiveMutation('clients.delete', {
  onSuccess: () => {
    open.value = false
    toast.success(t('clients.removed'))
  },
})

const destroy = async () => {
  if (!shown.value) return
  const confirmed = await confirm({
    title: t('clients.deleteTitle'),
    message: t('clients.deleteConfirm', { client: shown.value.name }),
    confirmLabel: t('actions.remove'),
    variant: 'destructive',
  })

  if (confirmed) remove.mutate({ id: shown.value.id })
}

/** Focus lands on the panel, not on its first button, whose tooltip would open with it. */
const focusPanel = (event: Event) => {
  event.preventDefault()
  if (event.target instanceof HTMLElement) event.target.focus()
}

const openProjects = () => {
  if (!shown.value) return
  open.value = false
  void scope.selectClient(shown.value.id)
}
</script>

<template>
  <Sheet v-model:open="open">
    <SheetContent
      class="grid w-full content-start gap-0 overflow-y-auto p-0 sm:max-w-lg"
      @open-auto-focus="focusPanel"
    >
      <template v-if="shown">
        <div class="border-b border-border p-5 pr-12">
          <SheetHeaderCombined
            :title="shown.name"
            :description="t(`clients.rightsHint.${shown.rights}`)"
          />
        </div>

        <section
          class="grid gap-3 border-b border-border p-5"
          aria-labelledby="client-people-title"
        >
          <h3
            id="client-people-title"
            class="text-base font-semibold text-primary select-none"
          >
            {{ t('clients.people.title') }}
          </h3>

          <p
            v-if="shown.people.length === 0 && shown.invites.length === 0"
            class="text-sm text-muted"
          >
            {{ t('clients.people.none') }}
          </p>
          <ul
            v-else
            class="grid gap-1"
          >
            <li
              v-for="person in shown.people"
              :key="person.id"
              class="flex min-h-11 items-center gap-3"
            >
              <UserAvatar :name="person.name" />
              <div class="grid min-w-0 flex-1">
                <span class="truncate text-sm font-medium text-primary">{{ person.name }}</span>
                <span class="truncate text-sm text-muted select-text">{{ person.email }}</span>
              </div>
              <SimpleTooltip
                v-if="can('users.manage')"
                :tooltip="t('users.removeTitle')"
              >
                <Button
                  variant="ghost"
                  size="icon"
                  :aria-label="t('clients.people.remove', { name: person.name })"
                  @click="removePerson(person)"
                >
                  <Icon name="lucide:user-minus" />
                </Button>
              </SimpleTooltip>
            </li>
            <li
              v-for="pending in shown.invites"
              :key="pending.id"
              class="flex min-h-11 items-center gap-3"
            >
              <span
                class="flex size-8 shrink-0 items-center justify-center rounded-xl bg-fill text-muted"
                aria-hidden="true"
              >
                <Icon
                  name="lucide:mail"
                  size="16"
                />
              </span>
              <div class="grid min-w-0 flex-1">
                <span class="truncate text-sm font-medium text-primary select-text">{{
                  pending.email
                }}</span>
                <span class="truncate text-sm text-muted">
                  {{
                    pending.expired
                      ? t('clients.people.expired')
                      : t('clients.people.invited', { when: relative(pending.expiresAt) })
                  }}
                </span>
              </div>
              <template v-if="can('invites.manage')">
                <SimpleTooltip :tooltip="t('users.invites.resend')">
                  <Button
                    variant="ghost"
                    size="icon"
                    :aria-label="t('clients.people.resend', { email: pending.email })"
                    @click="resend(pending)"
                  >
                    <Icon name="lucide:send" />
                  </Button>
                </SimpleTooltip>
                <SimpleTooltip :tooltip="t('actions.revoke')">
                  <Button
                    variant="ghost"
                    size="icon"
                    :aria-label="t('clients.people.revoke', { email: pending.email })"
                    @click="revoke(pending)"
                  >
                    <Icon name="lucide:x" />
                  </Button>
                </SimpleTooltip>
              </template>
            </li>
          </ul>

          <form
            v-if="manages"
            class="flex items-start gap-2"
            @submit.prevent="sendInvite"
          >
            <FormField
              id="client-invite-email"
              v-model="email"
              type="email"
              autocomplete="off"
              class="flex-1"
              :label="t('clients.people.inviteLabel')"
              :error="inviteError"
            />
            <Button
              type="submit"
              class="mt-[1.625rem]"
              :loading="invite.isPending.value"
              :disabled="!email"
            >
              {{ t('clients.sendInvite') }}
            </Button>
          </form>
        </section>

        <section
          class="grid gap-3 border-b border-border p-5"
          aria-labelledby="client-projects-title"
        >
          <h3
            id="client-projects-title"
            class="text-base font-semibold text-primary select-none"
          >
            {{ t('clients.fields.projects') }}
          </h3>
          <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-sm text-muted">
              {{
                shown.projects === 0
                  ? t('clients.projects.none')
                  : t('clients.projects.count', { count: shown.projects })
              }}
            </p>
            <Button
              v-if="shown.projects > 0"
              size="sm"
              @click="openProjects"
            >
              {{ t('clients.projects.open') }}
              <Icon name="lucide:arrow-right" />
            </Button>
          </div>
        </section>

        <form
          v-if="manages"
          class="grid gap-4 border-b border-border p-5"
          @submit.prevent="save"
        >
          <h3 class="text-base font-semibold text-primary select-none">
            {{ t('clients.details') }}
          </h3>
          <FormField
            id="client-sheet-name"
            v-model="name"
            :label="t('clients.fields.name')"
            :error="nameError"
            required
          />
          <ClientRightsField v-model="rights" />
          <div>
            <Button
              variant="primary"
              type="submit"
              :loading="update.isPending.value"
              :disabled="!dirty || !name.trim()"
            >
              {{ t('actions.save') }}
            </Button>
          </div>
        </form>

        <section
          v-if="manages"
          class="grid gap-3 p-5"
          aria-labelledby="client-remove-title"
        >
          <h3
            id="client-remove-title"
            class="text-base font-semibold text-destructive select-none"
          >
            {{ t('clients.deleteTitle') }}
          </h3>
          <p class="text-sm text-muted">
            {{ shown.projects > 0 ? t('clients.deleteBlocked') : t('clients.deleteHint') }}
          </p>
          <div>
            <Button
              variant="destructive"
              :disabled="shown.projects > 0"
              :loading="remove.isPending.value"
              @click="destroy"
            >
              {{ t('clients.deleteTitle') }}
            </Button>
          </div>
        </section>
      </template>
    </SheetContent>
  </Sheet>

  <PasswordConfirmDialog
    v-model:open="stepUp.confirmOpen.value"
    @confirmed="stepUp.onConfirmed"
  />
</template>
