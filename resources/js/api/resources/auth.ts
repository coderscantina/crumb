import type {
  AuthenticationResponseJSON,
  PublicKeyCredentialCreationOptionsJSON,
  PublicKeyCredentialRequestOptionsJSON,
  RegistrationResponseJSON,
} from '@simplewebauthn/browser'

import { BaseResource } from '~/api/resources/base-resource'

export interface LoginPayload {
  email: string
  password: string
  remember?: boolean
}

export interface RegisterPayload {
  name: string
  email: string
  password: string
  password_confirmation: string
  locale?: string
}

export interface ResetPasswordPayload {
  token: string
  email: string
  password: string
  password_confirmation: string
}

export class AuthResource extends BaseResource {
  protected basePath = '/auth'

  me(): Promise<App.Data.MeData> {
    return this.client.get(`${this.basePath}/me`)
  }

  login(payload: LoginPayload, totpCode?: string): Promise<{ message: string }> {
    return this.client.post(`${this.basePath}/login`, payload, {
      headers: totpCode ? { 'X-TOTP-Code': totpCode } : {},
    })
  }

  logout(): Promise<void> {
    return this.client.post(`${this.basePath}/logout`)
  }

  register(payload: RegisterPayload): Promise<{ user: App.Data.UserData }> {
    return this.client.post(`${this.basePath}/register`, payload)
  }

  forgotPassword(email: string): Promise<{ message: string }> {
    return this.client.post(`${this.basePath}/password/forgot`, { email })
  }

  resetPassword(payload: ResetPasswordPayload): Promise<{ message: string }> {
    return this.client.post(`${this.basePath}/password/reset`, payload)
  }

  confirmPassword(password: string): Promise<{ message: string }> {
    return this.client.post(`${this.basePath}/password/confirm`, { password })
  }

  resendVerification(): Promise<{ message: string }> {
    return this.client.post(`${this.basePath}/email/resend`)
  }

  twoFactorSetup(): Promise<{ secret: string; url: string }> {
    return this.client.post(`${this.basePath}/2fa/setup`)
  }

  twoFactorConfirm(code: string): Promise<{ backup_codes: string[] }> {
    return this.client.post(`${this.basePath}/2fa/confirm`, { code })
  }

  twoFactorDisable(): Promise<{ message: string }> {
    return this.client.post(`${this.basePath}/2fa/disable`)
  }

  twoFactorBackupCodes(): Promise<{ backup_codes: string[] }> {
    return this.client.post(`${this.basePath}/2fa/backup-codes`)
  }

  passkeyLoginOptions(): Promise<{ options: PublicKeyCredentialRequestOptionsJSON }> {
    return this.client.post(`${this.basePath}/passkeys/login/options`)
  }

  passkeyLogin(
    credential: AuthenticationResponseJSON,
    remember = false
  ): Promise<{ message: string }> {
    return this.client.post(`${this.basePath}/passkeys/login`, { credential, remember })
  }

  passkeys(): Promise<App.Data.PasskeyData[]> {
    return this.client.get(`${this.basePath}/passkeys`)
  }

  passkeyOptions(): Promise<{ options: PublicKeyCredentialCreationOptionsJSON }> {
    return this.client.post(`${this.basePath}/passkeys/options`)
  }

  addPasskey(name: string, credential: RegistrationResponseJSON): Promise<App.Data.PasskeyData> {
    return this.client.post(`${this.basePath}/passkeys`, { name, credential })
  }

  renamePasskey(id: string, name: string): Promise<App.Data.PasskeyData> {
    return this.client.patch(`${this.basePath}/passkeys/${encodeURIComponent(id)}`, { name })
  }

  removePasskey(id: string): Promise<void> {
    return this.client.delete(`${this.basePath}/passkeys/${encodeURIComponent(id)}`)
  }
}
