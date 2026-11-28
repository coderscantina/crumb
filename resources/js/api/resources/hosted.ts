import { BaseResource } from '~/api/resources/base-resource'

export interface WaitlistPayload {
  email: string
  name: string
  agency: string
  note?: string
}

export interface CompleteSignupPayload {
  token: string
  agency: string
  name?: string
  password?: string
  password_confirmation?: string
}

/** Hosted crumb's waitlist, signup and DPA step (docs/hosted.md). */
export class HostedResource extends BaseResource {
  protected basePath = '/auth'

  joinWaitlist(payload: WaitlistPayload): Promise<void> {
    return this.client.post(`${this.basePath}/waitlist`, payload)
  }

  signup(id: string, token: string): Promise<App.Data.PublicSignupData> {
    return this.client.get(`${this.basePath}/signups/${encodeURIComponent(id)}`, { token })
  }

  completeSignup(id: string, payload: CompleteSignupPayload): Promise<{ user: App.Data.UserData }> {
    return this.client.post(`${this.basePath}/signups/${encodeURIComponent(id)}`, payload)
  }

  dpa(): Promise<App.Data.DpaData> {
    return this.client.get(`${this.basePath}/dpa`)
  }

  acceptDpa(version: string): Promise<void> {
    return this.client.post(`${this.basePath}/dpa`, { version, accept: true })
  }
}
