<script setup lang="ts">
/**
 * A service's brand logo on a white tile, which keeps dark marks legible in
 * dark mode, looked up by catalogue key in
 * `assets/services/<key>.svg`. A service from outside the catalogue gets its
 * initial instead, or nothing with `optional`, where a letter would be noise.
 * `sm` is a 20px tile for inline use, `md` the 32px default.
 */
const props = withDefaults(
  defineProps<{
    logoKey: string | null
    name: string
    optional?: boolean
    size?: 'sm' | 'md'
  }>(),
  { size: 'md' }
)

const sizes = {
  sm: { tile: 'size-5', logo: 'p-0.5', initial: 'text-xs' },
  md: { tile: 'size-8', logo: 'p-1.5', initial: 'text-sm' },
} as const

const classes = computed(() => sizes[props.size])
const url = computed(() => (props.logoKey ? logoUrl(props.logoKey) : null))
const initial = computed(() => props.name.trim().charAt(0).toUpperCase() || '?')
</script>

<script lang="ts">
const logos = import.meta.glob<string>('../../assets/services/*.svg', {
  eager: true,
  query: '?url',
  import: 'default',
})

const byKey = new Map(
  Object.entries(logos).map(([path, url]) => [path.slice(path.lastIndexOf('/') + 1, -4), url])
)

/** The logo's URL for a catalogue key, or `null` when the catalogue has none. */
export const logoUrl = (key: string): string | null => byKey.get(key) ?? null
</script>

<template>
  <span
    v-if="url || !optional"
    class="inline-flex shrink-0 items-center justify-center overflow-hidden rounded-control border border-border"
    :class="[classes.tile, url ? ['bg-white', classes.logo] : 'bg-fill']"
    aria-hidden="true"
  >
    <img
      v-if="url"
      :src="url"
      alt=""
      class="size-full object-contain"
      loading="lazy"
    />
    <span
      v-else
      class="font-semibold text-muted"
      :class="classes.initial"
      >{{ initial }}</span
    >
  </span>
</template>
