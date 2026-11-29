<script setup lang="ts">
import { ValidationError } from '@kit/reactive-vue'

import Icon from '~/components/Icon.vue'
import { Button } from '~/components/ui/button'
import { Dialog, DialogContent, DialogHeaderCombined } from '~/components/ui/dialog'
import { ComboboxField } from '~/components/ui/form'
import { Label } from '~/components/ui/label'
import { RadioGroup, RadioGroupItem } from '~/components/ui/radio-group'
import { Textarea } from '~/components/ui/textarea'
import { useReactiveMutation, useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * The operator suspends TCF for one project or every project of a team
 * (G3, `tcfSuspensions.create`). Two steps: what and why, then what happens
 * once confirmed, because the publish without TCF goes out at once and
 * without the client's approval.
 */
const open = defineModel<boolean>('open', { default: false })

const { t } = useI18n()

type Scope = 'project' | 'team'
const SCOPES: Scope[] = ['project', 'team']

const targets = useReactiveQuery('tcfSuspensions.targets')

const scope = ref<Scope>('project')
const target = ref('')
const reason = ref('')
const reviewing = ref(false)

watch(open, (value) => {
  if (!value) return
  scope.value = 'project'
  target.value = ''
  reason.value = ''
  reviewing.value = false
  create.reset()
})
watch(scope, () => (target.value = ''))

const teams = computed(() => {
  const counts = new Map<string, { name: string; count: number }>()
  for (const row of targets.data.value ?? []) {
    const team = counts.get(row.teamId) ?? { name: row.teamName, count: 0 }
    counts.set(row.teamId, { ...team, count: team.count + 1 })
  }
  return counts
})

const options = computed(() =>
  scope.value === 'project'
    ? (targets.data.value ?? []).map((row) => ({
        value: row.projectId,
        label: `${row.projectName} · ${row.teamName}`,
      }))
    : [...teams.value].map(([id, team]) => ({
        value: id,
        label: t('tcfSuspensions.teamOption', { team: team.name, count: team.count }),
      }))
)

/** What the review step names: the project and its team, or the team and how many TCF projects it has. */
const chosen = computed(() => {
  if (scope.value === 'project') {
    const row = targets.data.value?.find((item) => item.projectId === target.value)
    return row
      ? t('tcfSuspensions.projectTarget', { project: row.projectName, team: row.teamName })
      : ''
  }
  const team = teams.value.get(target.value)
  return team ? t('tcfSuspensions.teamTarget', { team: team.name, count: team.count }) : ''
})

const create = useReactiveMutation('tcfSuspensions.create', {
  onSuccess: () => (open.value = false),
  onError: () => (reviewing.value = false),
})

const errors = computed(() =>
  create.error.value instanceof ValidationError ? create.error.value.errors : {}
)

const ready = computed(() => target.value !== '' && reason.value.trim() !== '')

const submit = () => {
  if (!ready.value) return
  if (!reviewing.value) {
    reviewing.value = true
    return
  }
  create.mutate({
    projectId: scope.value === 'project' ? target.value : null,
    teamId: scope.value === 'team' ? target.value : null,
    reason: reason.value.trim(),
  })
}
</script>

<template>
  <Dialog v-model:open="open">
    <DialogContent class="max-w-xl">
      <DialogHeaderCombined
        :title="reviewing ? t('tcfSuspensions.reviewTitle') : t('tcfSuspensions.create')"
        :description="reviewing ? undefined : t('tcfSuspensions.formDescription')"
      />
      <form
        class="grid gap-4"
        data-suspend-dialog
        @submit.prevent="submit"
      >
        <template v-if="reviewing">
          <dl
            class="grid gap-3"
            data-suspend-review
          >
            <div class="grid gap-0.5">
              <dt class="text-sm text-muted">{{ t('tcfSuspensions.target') }}</dt>
              <dd class="font-medium text-primary">{{ chosen }}</dd>
            </div>
            <div class="grid gap-0.5">
              <dt class="text-sm text-muted">{{ t('tcfSuspensions.reason') }}</dt>
              <dd class="text-pretty whitespace-pre-line text-primary">{{ reason.trim() }}</dd>
            </div>
          </dl>
          <ul
            class="grid gap-2 rounded-control border border-destructive/40 bg-destructive-background/10 px-3 py-2.5 text-primary"
          >
            <li
              v-for="line in ['now', 'pending', 'lift']"
              :key="line"
              class="flex items-start gap-2.5"
            >
              <Icon
                :name="line === 'lift' ? 'lucide:info' : 'lucide:octagon-x'"
                class="mt-1 shrink-0"
                :class="line === 'lift' ? 'text-muted' : 'text-destructive'"
                aria-hidden="true"
              />
              {{ t(`tcfSuspensions.consequences.${line}`) }}
            </li>
          </ul>
        </template>

        <template v-else>
          <RadioGroup
            v-model="scope"
            class="grid gap-2 sm:grid-cols-2"
          >
            <label
              v-for="option in SCOPES"
              :key="option"
              class="flex cursor-pointer items-start gap-3 rounded-control px-3 py-3 shadow-[inset_0_0_0_1px_var(--color-border)] transition-colors duration-100 hover:bg-fill has-data-[state=checked]:bg-fill has-data-[state=checked]:shadow-[inset_0_0_0_1px_var(--color-border-strong)]"
              :data-scope="option"
            >
              <RadioGroupItem
                :value="option"
                class="mt-1"
              />
              <span class="grid gap-1">
                <span class="font-medium text-primary">{{
                  t(`tcfSuspensions.scopes.${option}`)
                }}</span>
                <span class="text-sm text-pretty text-muted">{{
                  t(`tcfSuspensions.scopes.${option}Hint`)
                }}</span>
              </span>
            </label>
          </RadioGroup>

          <ComboboxField
            id="suspend-target"
            v-model="target"
            name="target"
            searchable
            :label="t(`tcfSuspensions.scopes.${scope}`)"
            :placeholder="
              scope === 'project' ? 'tcfSuspensions.pickProject' : 'tcfSuspensions.pickTeam'
            "
            empty-text="tcfSuspensions.noTargets"
            :options="options"
            :error="errors.projectId?.[0] ?? errors.teamId?.[0]"
          />

          <div class="grid gap-1.5">
            <Label for="suspend-reason">{{ t('tcfSuspensions.reason') }}</Label>
            <Textarea
              id="suspend-reason"
              v-model="reason"
              :rows="3"
              :placeholder="t('tcfSuspensions.reasonPlaceholder')"
              :aria-invalid="errors.reason ? true : undefined"
            />
            <p class="text-sm text-muted">{{ t('tcfSuspensions.reasonHint') }}</p>
            <p
              v-if="errors.reason"
              class="text-sm text-destructive"
            >
              {{ errors.reason[0] }}
            </p>
          </div>
        </template>

        <div class="flex justify-end gap-2">
          <Button
            type="button"
            variant="ghost"
            @click="reviewing ? (reviewing = false) : (open = false)"
          >
            {{ reviewing ? t('tcfSuspensions.back') : t('actions.cancel') }}
          </Button>
          <Button
            :variant="reviewing ? 'destructive' : 'primary'"
            type="submit"
            :loading="create.isPending.value"
            :disabled="!ready"
          >
            {{ reviewing ? t('tcfSuspensions.confirm') : t('tcfSuspensions.next') }}
          </Button>
        </div>
      </form>
    </DialogContent>
  </Dialog>
</template>
