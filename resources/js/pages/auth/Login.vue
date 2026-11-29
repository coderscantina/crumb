<script setup lang="ts">
import {
  browserSupportsWebAuthn,
  browserSupportsWebAuthnAutofill,
  startAuthentication,
  WebAuthnAbortService,
} from '@simplewebauthn/browser'

import { api } from '~/api'
import AuthPanel from '~/components/app/AuthPanel.vue'
import FormField from '~/components/FormField.vue'
import Icon from '~/components/Icon.vue'
import { Alert } from '~/components/ui/alert'
import { Button } from '~/components/ui/button'
import { Checkbox } from '~/components/ui/checkbox'
import { InputOTP, InputOTPGroup, InputOTPSlot } from '~/components/ui/input-otp'
import { Label } from '~/components/ui/label'
import { Separator } from '~/components/ui/separator'
import { useAuth } from '~/composables/useAuth'
import { useFormErrors } from '~/composables/useFormErrors'
import { usePageMeta } from '~/composables/usePageMeta'
import { passkeyCancelled } from '~/lib/passkeys'
import { runtimeConfig } from '~/lib/runtime-config'
import { useI18n } from '~/plugins/i18n'
import { errorCode } from '~/types/api'

const { t } = useI18n()
const auth = useAuth()
const route = useRoute()
const router = useRouter()
const errors = useFormErrors()

const email = ref('')
const password = ref('')
const remember = ref(false)
const totp = ref('')
const requiresTotp = ref(false)
const loading = ref(false)

const verified = computed(() => route.query.verified === '1')

const showTotp = computed(() => requiresTotp.value)

const passkeySupported = browserSupportsWebAuthn()
const passkeyLoading = ref(false)

usePageMeta(() => ({ title: t('auth.login.title') }))

/**
 * Password-manager inline menus close on focusout. Signing in navigates
 * away, so an autofilled field would unmount while focused and leave the
 * menu floating over the dashboard. Blur first.
 */
const blurActive = () => {
  if (document.activeElement instanceof HTMLElement) document.activeElement.blur()
}

const submit = async () => {
  if (loading.value) return

  loading.value = true
  errors.clear()
  blurActive()

  try {
    await auth.login(
      email.value,
      password.value,
      requiresTotp.value ? totp.value : undefined,
      remember.value
    )
    await router.push(auth.returnPath(route.query.return))
  } catch (error) {
    if (errorCode(error) === 'TOTP_VERIFICATION_REQUIRED') {
      requiresTotp.value = true
      totp.value = ''
    } else {
      // A rejected code is a retry, not a restart: keep the step, clear the code.
      if (requiresTotp.value) totp.value = ''
      errors.capture(error)
    }
  } finally {
    loading.value = false
  }
}

/**
 * One passkey ceremony: from the button, or with `autofill` from the
 * passkeys the browser lists under the email field. The button's ceremony
 * aborts the autofill one, and the server keeps only the newest challenge,
 * so the two never race. Autofill waits in the background, so until a
 * passkey is picked its failures are nobody's to read. Any other ending
 * that does not sign in puts the autofill back.
 */
const signInWithPasskey = async (autofill: boolean): Promise<void> => {
  let picked = false
  if (!autofill) {
    errors.clear()
    passkeyLoading.value = true
  }

  try {
    const { options } = await api.auth.passkeyLoginOptions()
    const credential = await startAuthentication({
      optionsJSON: options,
      useBrowserAutofill: autofill,
    })
    picked = true
    passkeyLoading.value = true
    blurActive()
    await auth.loginWithPasskey(credential, remember.value)
    await router.push(auth.returnPath(route.query.return))
    return
  } catch (error) {
    if (autofill && !picked) return
    if (!passkeyCancelled(error)) errors.capture(error)
  } finally {
    passkeyLoading.value = false
  }

  void offerAutofill()
}

const offerAutofill = async (): Promise<void> => {
  if (await browserSupportsWebAuthnAutofill()) void signInWithPasskey(true)
}

onMounted(offerAutofill)
onBeforeUnmount(() => WebAuthnAbortService.cancelCeremony())
</script>

<template>
  <AuthPanel
    :title="showTotp ? t('auth.login.totpTitle') : t('auth.login.title')"
    :description="showTotp ? t('auth.login.totpDescription') : t('auth.login.description')"
  >
    <Alert
      v-if="verified && !showTotp"
      color="success"
      variant="modern"
      icon="lucide:mail-check"
    >
      {{ t('auth.login.verified') }}
    </Alert>

    <form
      class="grid gap-5"
      @submit.prevent="submit"
    >
      <!-- The credentials stay mounted through the TOTP step so the browser
           keeps the autofilled values; hiding them would drop the password. -->
      <template v-if="!showTotp">
        <FormField
          id="email"
          v-model="email"
          type="email"
          autocomplete="username webauthn"
          autofocus
          :label="t('auth.fields.email')"
          :error="errors.fields.value.email"
          required
        />
        <div class="grid gap-2">
          <FormField
            id="password"
            v-model="password"
            type="password"
            autocomplete="current-password"
            :label="t('auth.fields.password')"
            :error="errors.fields.value.password"
            required
          />
          <div class="flex items-center justify-between gap-3">
            <div class="flex items-center gap-2">
              <Checkbox
                id="remember"
                v-model="remember"
              />
              <Label
                for="remember"
                class="cursor-pointer text-muted"
              >
                {{ t('auth.login.remember') }}
              </Label>
            </div>
            <RouterLink
              :to="{ name: 'forgot-password' }"
              class="text-sm text-muted hover:text-primary hover:underline"
            >
              {{ t('auth.login.forgot') }}
            </RouterLink>
          </div>
        </div>
      </template>

      <div
        v-else
        class="grid justify-items-center gap-3"
      >
        <InputOTP
          v-model="totp"
          :maxlength="6"
          autofocus
          @complete="submit"
        >
          <InputOTPGroup>
            <InputOTPSlot
              v-for="index in 6"
              :key="index"
              :index="index - 1"
            />
          </InputOTPGroup>
        </InputOTP>
        <button
          type="button"
          class="cursor-pointer text-sm text-muted hover:text-primary hover:underline"
          @click="((requiresTotp = false), (totp = ''), errors.clear())"
        >
          {{ t('auth.login.totpBack') }}
        </button>
      </div>

      <Alert
        v-if="errors.message.value"
        color="destructive"
        icon="lucide:circle-alert"
      >
        {{ errors.message.value }}
      </Alert>

      <Button
        variant="accent"
        type="submit"
        class="w-full"
        :loading="loading"
      >
        {{ t('auth.login.submit') }}
      </Button>

      <template v-if="passkeySupported && !showTotp">
        <Separator
          :label="t('auth.login.or')"
          class="my-1"
        />
        <Button
          type="button"
          class="w-full"
          :loading="passkeyLoading"
          @click="signInWithPasskey(false)"
        >
          <Icon name="lucide:fingerprint" />
          {{ t('auth.login.passkey') }}
        </Button>
      </template>
    </form>

    <template
      v-if="runtimeConfig.features.hosted && !showTotp"
      #footer
    >
      {{ t('auth.login.noAccount') }}
      <RouterLink
        :to="{ name: 'waitlist' }"
        class="font-medium text-primary hover:underline"
      >
        {{ t('hosted.waitlist.link') }}
      </RouterLink>
    </template>
    <template
      v-else-if="runtimeConfig.features.registration && !showTotp"
      #footer
    >
      {{ t('auth.login.noAccount') }}
      <RouterLink
        :to="{ name: 'register' }"
        class="font-medium text-primary hover:underline"
      >
        {{ t('auth.login.register') }}
      </RouterLink>
    </template>
  </AuthPanel>
</template>
