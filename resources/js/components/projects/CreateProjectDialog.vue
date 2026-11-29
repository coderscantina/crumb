<script setup lang="ts">
import { ValidationError } from '@kit/reactive-vue'

import FormField from '~/components/FormField.vue'
import { Button } from '~/components/ui/button'
import { Checkbox } from '~/components/ui/checkbox'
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
 *
 * When the team already has projects, the new one can start from one of
 * them, of any client: its look, services, scripts, policy and text changes,
 * picked per group and copied once. The team's template is preselected.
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

const NONE = 'none'
const GROUPS = [
  'theme',
  'services',
  'scripts',
  'policy',
  'texts',
  'locales',
  'tcf',
  'links',
] as const satisfies readonly App.Enums.ProjectCopyGroup[]
/** Picked only by hand: the links are usually the site's own. */
const PICKED = GROUPS.filter((group) => group !== 'links')
const copyFrom = ref(NONE)
const copy = ref<App.Enums.ProjectCopyGroup[]>([...PICKED])

const projects = useReactiveQuery(
  'projects.list',
  { clientId: null },
  { enabled: open, list: true }
)
const copyOptions = computed(() => [
  { value: NONE, label: t('projects.copy.none') },
  ...(projects.data.value ?? []).map((project) => ({
    value: project.id,
    label: project.isTemplate
      ? t('projects.copy.template', { project: project.name })
      : `${project.name} (${project.clientName})`,
  })),
])
const templateId = computed(() => projects.data.value?.find((project) => project.isTemplate)?.id)
const preselect = () => {
  copyFrom.value = templateId.value ?? NONE
}
watch(templateId, preselect)

/** The copied languages bring their own default language. */
const copiesLocales = computed(() => copyFrom.value !== NONE && copy.value.includes('locales'))

const toggle = (group: App.Enums.ProjectCopyGroup, on: boolean | 'indeterminate') => {
  copy.value = on === true ? [...copy.value, group] : copy.value.filter((other) => other !== group)
}

watch(open, (value) => {
  if (!value) return
  name.value = ''
  domains.value = ''
  preselect()
  copy.value = [...PICKED]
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
    copyFrom: copyFrom.value === NONE ? null : copyFrom.value,
    copy: copyFrom.value === NONE ? [] : copy.value,
  })
</script>

<template>
  <Dialog v-model:open="open">
    <DialogContent
      class="max-w-lg"
      scroll-body
    >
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
          v-if="!copiesLocales"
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
        <template v-if="(projects.data.value ?? []).length > 0">
          <SelectField
            id="project-copy-from"
            v-model="copyFrom"
            name="copyFrom"
            :label="t('projects.copy.from')"
            :options="copyOptions"
            :error="fieldError('copyFrom')"
          />
          <fieldset
            v-if="copyFrom !== NONE"
            class="grid gap-2.5"
            data-copy-groups
          >
            <legend class="mb-1.5 text-sm text-pretty text-muted">
              {{ t('projects.copy.hint') }}
            </legend>
            <label
              v-for="group in GROUPS"
              :key="group"
              class="flex cursor-pointer items-start gap-3"
            >
              <Checkbox
                class="mt-0.5"
                :model-value="copy.includes(group)"
                :data-copy="group"
                @update:model-value="(on) => toggle(group, on)"
              />
              <span class="grid gap-0.5">
                <span class="font-medium text-primary">{{
                  t(`projects.copy.groups.${group}`)
                }}</span>
                <span class="text-sm text-pretty text-muted">{{
                  t(`projects.copy.hints.${group}`)
                }}</span>
              </span>
            </label>
          </fieldset>
        </template>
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
