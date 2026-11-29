<script setup lang="ts">
import { api } from '~/api'
import Icon from '~/components/Icon.vue'
import { Button } from '~/components/ui/button'
import { useI18n } from '~/plugins/i18n'
import { isHttpError } from '~/types/api'

/**
 * The team logo: uploads on pick, no separate save. Shown on a white tile,
 * the way the shell shows it, so a dark mark stays legible in dark mode.
 */
const props = defineProps<{ logoUrl: string | null }>()
const emit = defineEmits<{ changed: [branding: App.Data.BrandingData] }>()

const { t } = useI18n()

const input = ref<HTMLInputElement | null>(null)
const busy = ref(false)
const error = ref<string | null>(null)

const run = async (request: () => Promise<App.Data.BrandingData>) => {
  busy.value = true
  error.value = null
  try {
    emit('changed', await request())
  } catch (caught) {
    error.value =
      (isHttpError(caught) ? caught.data?.errors?.logo?.[0] : undefined) ??
      t('branding.logo.failed')
  } finally {
    busy.value = false
    if (input.value) input.value.value = ''
  }
}

const upload = (file: File | undefined) => {
  if (file) void run(() => api.brandings.uploadLogo(file))
}

const remove = () => run(() => api.brandings.removeLogo())
</script>

<template>
  <div class="flex flex-wrap items-center gap-4">
    <div
      class="grid h-16 w-32 shrink-0 place-items-center overflow-hidden rounded-lg border border-border bg-white p-2"
    >
      <img
        v-if="props.logoUrl"
        :src="props.logoUrl"
        :alt="t('branding.logo.current')"
        class="size-full object-contain"
      />
      <Icon
        v-else
        name="lucide:image"
        size="20"
        class="text-gray-400"
      />
    </div>

    <div class="grid gap-1.5">
      <div class="flex gap-2">
        <Button
          type="button"
          size="sm"
          :loading="busy"
          @click="input?.click()"
        >
          <Icon name="lucide:upload" />
          {{ props.logoUrl ? t('branding.logo.replace') : t('branding.logo.upload') }}
        </Button>
        <Button
          v-if="props.logoUrl"
          type="button"
          variant="ghost"
          size="sm"
          :disabled="busy"
          @click="remove"
        >
          {{ t('actions.remove') }}
        </Button>
      </div>
      <p class="text-xs text-muted">{{ t('branding.logo.hint') }}</p>
      <p
        v-if="error"
        class="text-xs text-destructive"
        role="alert"
      >
        {{ error }}
      </p>
    </div>

    <input
      ref="input"
      type="file"
      accept="image/png,image/jpeg,image/webp"
      class="hidden"
      @change="upload(($event.target as HTMLInputElement).files?.[0])"
    />
  </div>
</template>
