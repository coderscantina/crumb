<script setup lang="ts">
import { ValidationError } from '@kit/reactive-vue'

import FormField from '~/components/FormField.vue'
import { Button } from '~/components/ui/button'
import { Dialog, DialogContent, DialogHeaderCombined } from '~/components/ui/dialog'
import { SelectField } from '~/components/ui/form'
import { Label } from '~/components/ui/label'
import { Textarea } from '~/components/ui/textarea'
import { lines } from '~/lib/lines'
import { useReactiveMutation, useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * Starts a project for a client. It opens on the new project's page.
 * `forClient` is the id of the client to start with, when the caller knows one.
 */
const props = defineProps<{ forClient?: string | null }>()
const open = defineModel<boolean>('open', { default: false })

const { t } = useI18n()
const router = useRouter()

const clients = useReactiveQuery('clients.list', undefined, { enabled: open })
const sources = useReactiveQuery('projects.textSources', undefined, { enabled: open })

const clientId = ref<string>('')
const name = ref('')
const domains = ref('')
const defaultLocale = ref('de')

watch(open, (value) => {
  if (!value) return
  name.value = ''
  domains.value = ''
  if (props.forClient) clientId.value = props.forClient
})

watch(
  () => clients.data.value,
  (list) => {
    if (!clientId.value && list?.[0]) clientId.value = list[0].id
  },
  { immediate: true }
)

const create = useReactiveMutation('projects.create', {
  onSuccess: (project) => {
    open.value = false
    router.push({ name: 'project', params: { id: project.id } })
  },
})

const fieldError = (field: string): string | undefined => {
  const error = create.error.value
  if (!(error instanceof ValidationError)) return undefined
  return (
    error.first(field) ??
    Object.entries(error.errors).find(([key]) => key.startsWith(`${field}.`))?.[1][0]
  )
}

const save = () =>
  create.mutate({
    clientId: clientId.value,
    name: name.value,
    domains: lines(domains.value),
    defaultLocale: defaultLocale.value,
  })
</script>

<template>
  <Dialog v-model:open="open">
    <DialogContent class="max-w-lg">
      <DialogHeaderCombined
        :title="t('projects.createTitle')"
        :description="t('projects.createDescription')"
      />
      <form
        class="grid gap-4"
        @submit.prevent="save"
      >
        <SelectField
          id="project-client"
          v-model="clientId"
          name="clientId"
          :label="t('projects.fields.client')"
          :options="
            (clients.data.value ?? []).map((client) => ({ value: client.id, label: client.name }))
          "
          :error="fieldError('clientId')"
          :empty-text="t('projects.noClients')"
          required
        />
        <FormField
          id="project-name"
          v-model="name"
          :label="t('projects.fields.name')"
          :error="fieldError('name')"
          required
          autofocus
        />
        <div class="grid gap-1.5">
          <Label for="project-domains">{{ t('projects.fields.domains') }}</Label>
          <Textarea
            id="project-domains"
            v-model="domains"
            :rows="2"
            placeholder="www.example.com"
            class="font-mono text-sm"
          />
          <p
            v-if="fieldError('domains')"
            class="text-xs text-destructive"
          >
            {{ fieldError('domains') }}
          </p>
        </div>
        <SelectField
          id="project-locale"
          v-model="defaultLocale"
          name="defaultLocale"
          :label="t('projects.fields.defaultLocale')"
          :options="
            (sources.data.value ?? []).map((source) => ({
              value: source.locale,
              label: t(`projects.locales.${source.locale}`),
            }))
          "
          :error="fieldError('defaultLocale')"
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
            :loading="create.isPending.value"
            :disabled="!name.trim() || !clientId"
          >
            {{ t('projects.create') }}
          </Button>
        </div>
      </form>
    </DialogContent>
  </Dialog>
</template>
