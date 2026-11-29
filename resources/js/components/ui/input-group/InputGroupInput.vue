<script setup lang="ts">
import type { HTMLAttributes } from 'vue'

import { Input } from '~/components/ui/input'
import { cn } from '~/lib/utils'

const props = defineProps<{
  class?: HTMLAttributes['class']
}>()
</script>

<template>
  <Input
    data-slot="input-group-control"
    :class="
      cn(
        // The group wears the focus ring; a second one here would draw square
        // corners inside it.
        'flex-1 rounded-none border-0 bg-transparent shadow-none focus-visible:ring-0 focus-visible:outline-none',
        props.class
      )
    "
  />
</template>
