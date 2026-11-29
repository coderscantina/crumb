import { BaseResource } from '~/api/resources/base-resource'

/** The update step after new code was uploaded over a zip install (decision 0014). */
export class UpgradeResource extends BaseResource {
  protected basePath = '/api/upgrade'

  /** Runs the waiting migrations; owners and root only. Refresh `me` afterwards. */
  run(): Promise<{ version: string }> {
    return this.client.post(this.basePath)
  }
}
