<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import { Badge } from '~/components/ui/badge'
import { Button } from '~/components/ui/button'
import { useProjectPublish } from '~/composables/useProjectPublish'
import { usePublishDialog } from '~/composables/usePublishDialog'
import { projectRoute } from '~/lib/project-routes'
import { useI18n } from '~/plugins/i18n'

/**
 * The way to the publish review from every section of a project, in the
 * page title row. It shows only when something waits: changes that are not
 * live, a first publish, or a request the signed-in person may approve.
 */
const props = defineProps<{ project: App.Data.ProjectData }>()

const { t } = useI18n()
const { review } = usePublishDialog()
const { access, state, changes, hasChanges } = useProjectPublish(() => props.project)
</script>

<template>
  <Button
    v-if="state === 'pending' && access.canApprove.value"
    variant="accent"
    as-child
  >
    <RouterLink :to="projectRoute(project.id)">
      <Icon name="lucide:clipboard-check" />
      {{ t('projects.publish.reviewRequest') }}
    </RouterLink>
  </Button>
  <Button
    v-else-if="access.canPublish.value && (state === 'draft' || hasChanges)"
    variant="accent"
    data-publish
    @click="review"
  >
    <Icon name="lucide:upload" />
    <span class="max-sm:hidden">{{ t('projects.publish.review') }}</span>
    <span class="sm:hidden">{{ t('projects.publish.short') }}</span>
    <Badge
      v-if="state !== 'draft' && changes.length > 0"
      variant="primary"
      size="sm"
      class="-mr-1.5 bg-accent-foreground/20 text-accent-foreground tabular-nums"
    >
      {{ changes.length }}
    </Badge>
  </Button>
  <RouterLink
    v-else-if="state === 'pending'"
    :to="projectRoute(project.id)"
    class="rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
  >
    <Badge variant="warning">{{ t('projects.state.awaiting') }}</Badge>
  </RouterLink>
</template>
