<script setup lang="ts">
import StatPanel from '~/components/stats/StatPanel.vue'
import { Switch } from '~/components/ui/switch'
import { useI18n } from '~/plugins/i18n'

/**
 * Publisher restrictions in the simple form of 0023: for purposes 2, 7, 9
 * and 10, which vendors may base on legitimate interest, the publisher can
 * require consent instead. Applies to the vendors that declare the purpose
 * flexible; nothing is on by default.
 */
defineProps<{ disabled?: boolean }>()
const purposes = defineModel<number[]>({ required: true })

const { t } = useI18n()

/** `CompileTcf::RESTRICTABLE_PURPOSES`. */
const RESTRICTABLE = [2, 7, 9, 10] as const

const set = (purpose: number, on: boolean) => {
  const next = new Set(purposes.value)
  if (on) next.add(purpose)
  else next.delete(purpose)
  purposes.value = RESTRICTABLE.filter((id) => next.has(id))
}
</script>

<template>
  <StatPanel
    :title="t('projects.tcf.restrictions.title')"
    data-tcf-restrictions
  >
    <div class="grid gap-3">
      <p class="text-sm text-pretty text-muted">{{ t('projects.tcf.restrictions.hint') }}</p>
      <label
        v-for="purpose in RESTRICTABLE"
        :key="purpose"
        class="flex cursor-pointer items-start justify-between gap-4 rounded-control px-3 py-3 shadow-[inset_0_0_0_1px_var(--color-border)]"
        :data-purpose="purpose"
      >
        <span class="grid gap-0.5">
          <span class="font-medium text-primary">{{
            t(`projects.tcf.restrictions.purposes.${purpose}.name`)
          }}</span>
          <span class="text-sm text-pretty text-muted">{{
            t(`projects.tcf.restrictions.purposes.${purpose}.hint`)
          }}</span>
        </span>
        <Switch
          :model-value="purposes.includes(purpose)"
          class="mt-1"
          :disabled="disabled"
          :aria-label="`${t('projects.tcf.restrictions.switch')}: ${t(`projects.tcf.restrictions.purposes.${purpose}.name`)}`"
          @update:model-value="(on: boolean) => set(purpose, on)"
        />
      </label>
    </div>
  </StatPanel>
</template>
