<script setup lang="ts">
import { ValidationError } from '@kit/reactive-vue'

import FormField from '~/components/FormField.vue'
import { Button } from '~/components/ui/button'
import { Dialog, DialogContent, DialogHeaderCombined } from '~/components/ui/dialog'
import { Label } from '~/components/ui/label'
import { Switch } from '~/components/ui/switch'
import { Textarea } from '~/components/ui/textarea'
import { useReactiveMutation } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * Adds a custom category or edits one. A fixed category keeps its shipped
 * name and description; only whether it is preselected changes.
 */
const props = defineProps<{ projectId: string; category: App.Data.CategoryData | null }>()
const open = defineModel<boolean>('open', { default: false })

const { t } = useI18n()

const key = ref('')
const name = ref('')
const description = ref('')
const preselected = ref(false)

watch(open, (value) => {
  if (!value) return
  key.value = props.category?.key ?? ''
  name.value = props.category?.name ?? ''
  description.value = props.category?.description ?? ''
  preselected.value = props.category?.preselected ?? false
})

const close = () => {
  open.value = false
}

const create = useReactiveMutation('categories.create', { onSuccess: close })
const update = useReactiveMutation('categories.update', { onSuccess: close })

const fieldError = (field: string): string | undefined => {
  const error = create.error.value ?? update.error.value
  return error instanceof ValidationError ? error.first(field) : undefined
}

const fixed = computed(() => props.category?.fixed === true)

const save = () => {
  if (props.category) {
    update.mutate({
      id: props.category.id,
      preselected: preselected.value,
      name: fixed.value ? null : name.value,
      description: fixed.value ? null : description.value,
    })
  } else {
    create.mutate({
      projectId: props.projectId,
      key: key.value,
      name: name.value,
      description: description.value,
      preselected: preselected.value,
    })
  }
}
</script>

<template>
  <Dialog v-model:open="open">
    <DialogContent class="max-w-lg">
      <DialogHeaderCombined
        :title="
          category ? t('projects.categories.editTitle') : t('projects.categories.createTitle')
        "
      />
      <form
        class="grid gap-4"
        @submit.prevent="save"
      >
        <template v-if="!fixed">
          <FormField
            id="category-key"
            v-model="key"
            :label="t('projects.categories.fields.key')"
            :error="fieldError('key')"
            :readonly="category !== null"
            required
          />
          <FormField
            id="category-name"
            v-model="name"
            :label="t('projects.categories.fields.name')"
            :error="fieldError('name')"
            required
          />
          <div class="grid gap-1.5">
            <Label for="category-description">{{
              t('projects.categories.fields.description')
            }}</Label>
            <Textarea
              id="category-description"
              v-model="description"
              :rows="2"
            />
          </div>
        </template>
        <div
          v-if="category?.key !== 'necessary'"
          class="flex items-center justify-between gap-3"
        >
          <Label
            for="category-preselected"
            class="grid gap-0.5"
          >
            {{ t('projects.categories.fields.preselected') }}
            <span class="text-sm font-normal text-muted">{{
              t('projects.categories.preselectedHint')
            }}</span>
          </Label>
          <Switch
            id="category-preselected"
            v-model="preselected"
          />
        </div>
        <div class="flex justify-end gap-2">
          <Button
            type="button"
            variant="ghost"
            @click="close"
          >
            {{ t('actions.cancel') }}
          </Button>
          <Button
            variant="primary"
            type="submit"
            :loading="create.isPending.value || update.isPending.value"
          >
            {{ category ? t('actions.save') : t('projects.categories.add') }}
          </Button>
        </div>
      </form>
    </DialogContent>
  </Dialog>
</template>
