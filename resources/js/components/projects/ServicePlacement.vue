<script setup lang="ts">
import { useI18n } from '~/plugins/i18n'

/**
 * Where a service sits in the banner's settings: the project's categories
 * in banner order, each with the services visitors read under it, and the
 * one being added marked. A sketch of the settings layer, not the banner
 * itself; the Theme section has the real one.
 */
const props = defineProps<{
  categories: App.Data.CategoryData[]
  services: App.Data.ServiceData[]
  /** The service being added or moved, with the category it goes to. */
  adding: { name: string; categoryId: string }
}>()

const { t } = useI18n()

const rows = computed(() =>
  props.categories.map((category) => ({
    category,
    name: category.name ?? t(`projects.categories.${category.key}`),
    services: props.services
      .filter((service) => service.categoryId === category.id)
      .map((service) => service.name)
      .filter((name) => name !== props.adding.name),
    target: category.id === props.adding.categoryId,
  }))
)
</script>

<template>
  <ul
    class="grid divide-y divide-border/60 rounded-control border border-border text-sm select-none"
    :aria-label="t('projects.services.placement')"
  >
    <li
      v-for="row in rows"
      :key="row.category.id"
      class="grid gap-1 px-3 py-2"
      :class="row.target ? 'bg-fill' : ''"
    >
      <span class="flex items-center justify-between gap-3">
        <span
          class="font-medium"
          :class="row.target ? 'text-primary' : 'text-muted'"
          >{{ row.name }}</span
        >
        <span
          v-if="row.category.key === 'necessary'"
          class="text-xs text-muted"
          >{{ t('projects.services.alwaysOn') }}</span
        >
        <span
          v-else
          class="relative h-3.5 w-6 shrink-0 rounded-full bg-border-strong"
          aria-hidden="true"
        >
          <span class="absolute top-0.5 left-0.5 size-2.5 rounded-full bg-elevated" />
        </span>
      </span>
      <span
        v-if="row.target || row.services.length > 0"
        class="flex flex-wrap gap-x-1.5 gap-y-1"
      >
        <span
          v-for="name in row.services"
          :key="name"
          class="text-muted"
          >{{ name }}</span
        >
        <span
          v-if="row.target"
          class="rounded-sm bg-accent/15 px-1.5 font-medium text-primary"
          data-placement-new
          >{{ adding.name }}</span
        >
      </span>
    </li>
  </ul>
</template>
