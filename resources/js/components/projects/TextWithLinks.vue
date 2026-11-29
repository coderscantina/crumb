<script setup lang="ts">
import TextLinkChip from '~/components/projects/TextLinkChip.vue'
import { splitLinks, type TextLink } from '~/lib/banner-texts'

/** A banner text with its `{privacyPolicy}` and `{imprint}` placeholders drawn as chips. */
defineProps<{
  text: string
  links: Record<TextLink, { label: string; url: string | null }>
}>()
</script>

<template>
  <template
    v-for="(part, index) in splitLinks(text)"
    :key="index"
  >
    <TextLinkChip
      v-if="'link' in part"
      :label="links[part.link].label"
      :url="links[part.link].url"
    />
    <template v-else>{{ part.text }}</template>
  </template>
</template>
