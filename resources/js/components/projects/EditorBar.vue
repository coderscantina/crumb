<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import { Button } from '~/components/ui/button'
import { useShortcut } from '~/composables/useShortcuts'
import { useI18n } from '~/plugins/i18n'

/**
 * The save row of a project editor. At rest it is the last row of the form.
 * Once something is edited it stays in view at the bottom of the canvas, so
 * a long form never hides its save button, and it says when a colleague
 * changed the same settings in the meantime. Cmd or Ctrl with S saves.
 * The default slot sits before Discard, for a button such as the phone's
 * preview.
 */
const props = defineProps<{
  dirty: boolean
  saving: boolean
  /** How many edited settings someone else changed since. */
  conflicts?: number
  /** Why saving is not possible right now, shown in place of the hint. */
  blocked?: string
  label?: string
}>()
const emit = defineEmits<{ save: []; reset: [] }>()

const { t } = useI18n()

const save = () => {
  if (props.dirty && !props.saving && !props.blocked) emit('save')
}

useShortcut({
  keys: 'mod+s',
  scope: 'editor',
  description: () => t('projects.editor.save'),
  handler: save,
  allowInInput: true,
})
</script>

<template>
  <div
    class="z-10 flex flex-wrap items-center justify-end gap-x-4 gap-y-2 rounded-panel py-2 transition-[background-color,box-shadow] duration-100 motion-reduce:transition-none"
    :class="
      dirty
        ? 'sticky bottom-[calc(var(--shell-tabbar-height)+env(safe-area-inset-bottom)+0.5rem)] border border-popover-border bg-popover px-3 shadow-soft-lg lg:bottom-0'
        : 'border border-transparent px-3'
    "
    :data-dirty="dirty"
  >
    <p
      v-if="dirty"
      class="mr-auto flex min-w-0 items-start gap-2 text-sm text-pretty"
      :class="conflicts || blocked ? 'text-primary' : 'text-muted'"
      role="status"
    >
      <Icon
        v-if="conflicts || blocked"
        name="lucide:triangle-alert"
        class="mt-0.5 shrink-0 text-warning"
        aria-hidden="true"
      />
      {{
        blocked ??
        (conflicts
          ? t('projects.editor.conflict', { count: conflicts })
          : t('projects.editor.unsaved'))
      }}
    </p>
    <div class="flex gap-2">
      <slot />
      <Button
        type="button"
        variant="ghost"
        :disabled="!dirty || saving"
        @click="emit('reset')"
      >
        {{ conflicts ? t('projects.editor.takeTheirs') : t('projects.editor.discard') }}
      </Button>
      <Button
        type="submit"
        variant="primary"
        :loading="saving"
        :disabled="!dirty || !!blocked"
        data-save
      >
        {{ conflicts ? t('projects.editor.saveMine') : (label ?? t('actions.save')) }}
      </Button>
    </div>
  </div>
</template>
