<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import CreateEnvironmentDialog from '~/components/projects/CreateEnvironmentDialog.vue'
import { Button } from '~/components/ui/button'
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuRadioGroup,
  DropdownMenuRadioItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '~/components/ui/dropdown-menu'
import { useProjectAccess } from '~/composables/useProjectAccess'
import { projectSectionOfRoute } from '~/lib/project-sections'
import { useI18n } from '~/plugins/i18n'

/**
 * The environment a project's sections show, in the page title row: production
 * or one of its test environments (0026). Switching keeps the section. The
 * right to edit production adds test environments.
 */
const props = defineProps<{ project: App.Data.ProjectData }>()

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const creating = ref(false)

const production = computed(() => props.project.environments[0])
const access = useProjectAccess(() => ({
  clientId: props.project.clientId,
  clientRights: props.project.clientRights,
}))

const label = (environment: App.Data.EnvironmentData) =>
  environment.name ?? t('projects.environments.production')

const select = (id: unknown) => {
  if (typeof id !== 'string' || id === props.project.id) return
  const section = projectSectionOfRoute(route.name)
  void router.push({ name: section ? String(route.name) : 'project', params: { id } })
}
</script>

<template>
  <DropdownMenu>
    <DropdownMenuTrigger as-child>
      <Button
        variant="default"
        data-environment-switch
        :class="project.parentId ? 'bg-info/12 hover:bg-info/20' : ''"
      >
        <Icon
          :name="project.parentId ? 'lucide:flask-conical' : 'lucide:globe'"
          :class="project.parentId ? 'text-info' : 'text-muted'"
        />
        <span class="sr-only">{{ t('projects.environments.label') }}:</span>
        <span class="max-w-40 truncate">{{
          project.environment ?? t('projects.environments.production')
        }}</span>
        <Icon
          name="lucide:chevrons-up-down"
          class="text-muted"
        />
      </Button>
    </DropdownMenuTrigger>
    <DropdownMenuContent
      align="end"
      class="min-w-56"
    >
      <DropdownMenuLabel>{{ t('projects.environments.label') }}</DropdownMenuLabel>
      <DropdownMenuRadioGroup
        :model-value="project.id"
        @update:model-value="select"
      >
        <DropdownMenuRadioItem
          v-for="environment in project.environments"
          :key="environment.id"
          :value="environment.id"
          :data-environment="environment.name ?? 'production'"
          class="gap-2"
        >
          <Icon
            :name="environment.name ? 'lucide:flask-conical' : 'lucide:globe'"
            class="text-muted"
          />
          <span class="truncate">{{ label(environment) }}</span>
        </DropdownMenuRadioItem>
      </DropdownMenuRadioGroup>
      <template v-if="access.canEdit.value && production">
        <DropdownMenuSeparator />
        <DropdownMenuItem
          data-environment-create
          @select="creating = true"
        >
          <Icon name="lucide:plus" />
          {{ t('projects.environments.create') }}
        </DropdownMenuItem>
      </template>
    </DropdownMenuContent>
  </DropdownMenu>
  <CreateEnvironmentDialog
    v-if="production"
    v-model:open="creating"
    :production-id="production.id"
    :project-name="project.name"
  />
</template>
