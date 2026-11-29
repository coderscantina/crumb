<script setup lang="ts">
/**
 * A service's brand logo on a white tile, which keeps dark marks legible in
 * dark mode, looked up by catalogue key in
 * `assets/services/<key>.svg`. A service from outside the catalogue gets its
 * initial instead, or nothing with `optional`, where a letter would be noise.
 */
const props = defineProps<{
  logoKey: string | null
  name: string
  optional?: boolean
}>()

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
    class="inline-flex size-8 shrink-0 items-center justify-center overflow-hidden rounded-control border border-border"
    :class="url ? 'bg-white p-1.5' : 'bg-fill'"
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
      class="text-sm font-semibold text-muted"
      >{{ initial }}</span
    >
  </span>
</template>
