<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import PromoteDialog from '~/components/projects/PromoteDialog.vue'
import { Button } from '~/components/ui/button'
import { useConfirm } from '~/composables/useConfirm'
import { useProjectAccess } from '~/composables/useProjectAccess'
import { useReactiveMutation } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * The coloured bar over every section of a test environment (0026): which
 * environment this is, that its visitors are not production's, and the two
 * ways out of it, promoting to production and deleting it.
 */
const props = defineProps<{ project: App.Data.ProjectData }>()

const { t } = useI18n()
const router = useRouter()
const { confirm } = useConfirm()
const access = useProjectAccess(() => props.project)
const promoting = ref(false)

const remove = useReactiveMutation('projects.delete', {
  onSuccess: () => {
    void router.push({ name: 'project', params: { id: props.project.parentId } })
  },
})

const deleteEnvironment = async () => {
  const confirmed = await confirm({
    title: t('projects.environments.deleteTitle'),
    message: t('projects.environments.deleteConfirm', { environment: props.project.environment }),
    confirmLabel: t('actions.remove'),
    variant: 'destructive',
  })
  if (confirmed) remove.mutate({ id: props.project.id })
}
</script>

<template>
  <div
    role="status"
    data-environment-bar
    class="mb-3 flex flex-wrap items-center gap-x-3 gap-y-2 rounded-control border border-info/30 bg-info/10 px-3 py-2"
  >
    <Icon
      name="lucide:flask-conical"
      class="shrink-0 text-info"
      aria-hidden="true"
    />
    <p class="min-w-0 flex-1 basis-64 text-pretty text-primary">
      <span class="font-medium">
        {{ t('projects.environments.bar', { environment: project.environment }) }}
      </span>
      <span class="text-muted">{{ t('projects.environments.barHint') }}</span>
    </p>
    <div class="flex flex-wrap items-center gap-2">
      <Button
        v-if="access.canEdit.value"
        variant="ghost"
        size="sm"
        :loading="remove.isPending.value"
        @click="deleteEnvironment"
      >
        <Icon name="lucide:trash-2" />
        {{ t('projects.environments.delete') }}
      </Button>
      <Button
        v-if="access.canPromote.value"
        variant="primary"
        size="sm"
        data-environment-promote
        @click="promoting = true"
      >
        <Icon name="lucide:arrow-up-from-line" />
        {{ t('projects.environments.promote') }}
      </Button>
    </div>
  </div>
  <PromoteDialog
    v-model:open="promoting"
    :project="project"
  />
</template>
