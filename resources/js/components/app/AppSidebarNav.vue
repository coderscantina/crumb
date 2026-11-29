<script setup lang="ts">
import AppNavLink from '~/components/app/AppNavLink.vue'
import Icon from '~/components/Icon.vue'
import { Skeleton } from '~/components/ui/skeleton'
import { useAuth } from '~/composables/useAuth'
import { useNavigation } from '~/composables/useNavigation'
import { useI18n } from '~/plugins/i18n'

defineProps<{ compact?: boolean }>()

const emit = defineEmits<{ navigate: [] }>()

const { t } = useI18n()
const auth = useAuth()
const { sections, back } = useNavigation()

// Abilities decide which items exist, so the nav has no honest shape until
// the session has loaded. Hold the space rather than popping items in.
const loading = computed(() => !auth.ready.value)
</script>

<template>
  <nav
    class="flex min-h-0 flex-1 flex-col gap-5 overflow-y-auto pt-1 pb-3"
    :aria-label="t('nav.label')"
  >
    <template v-if="loading">
      <div class="flex flex-col gap-shell-gap px-3">
        <Skeleton
          v-for="n in 4"
          :key="n"
          class="h-shell-row w-full"
        />
      </div>
    </template>

    <!-- The way out of a project or of settings, where the team's pages
         would start. The rail keeps it as the arrow alone. -->
    <div
      v-if="back && !loading"
      :class="compact ? 'px-2' : 'px-3'"
    >
      <RouterLink
        :to="back.to"
        class="flex h-shell-row w-full items-center gap-3 rounded-control px-3 text-sm font-medium text-sidebar-muted transition-colors duration-200 ease-butter hover:bg-sidebar-accent hover:text-sidebar-accent-foreground"
        :class="compact && 'justify-center px-0'"
        :aria-label="compact ? t(back.labelKey) : undefined"
        @click="emit('navigate')"
      >
        <Icon
          name="lucide:arrow-left"
          size="16"
          class="shrink-0"
          aria-hidden="true"
        />
        <span
          v-if="!compact"
          class="truncate"
        >
          {{ t(back.labelKey) }}
        </span>
      </RouterLink>
    </div>

    <div
      v-for="(section, index) in loading ? [] : sections"
      :key="section.labelKey ?? `section-${index}`"
      class="flex flex-col gap-shell-gap"
      :class="compact ? 'px-2' : 'px-3'"
    >
      <h2
        v-if="section.labelKey && !compact"
        class="truncate px-3 pb-1.5 text-xs font-medium text-sidebar-muted"
      >
        {{ t(section.labelKey) }}
      </h2>
      <!-- The rail has no room for a heading, so the group reads as a rule
           instead. Skipped on the first group, which needs no divider. -->
      <hr
        v-else-if="section.labelKey && index > 0"
        class="mx-2 mb-1 border-sidebar-border"
      />
      <AppNavLink
        v-for="item in section.items"
        :key="item.routeName"
        :item="item"
        :compact="compact"
        @navigate="emit('navigate')"
      />
    </div>
  </nav>
</template>
