import { BaseResource } from '~/api/resources/base-resource'

/**
 * The team logo. The rest of the branding is the reactive `branding.show`
 * and `branding.update`; this is for the upload.
 */
export class BrandingsResource extends BaseResource {
  protected basePath = '/api/brandings'

  uploadLogo(file: File): Promise<App.Data.BrandingData> {
    const body = new FormData()
    body.append('logo', file, file.name)

    return this.client.post(`${this.basePath}/logo`, body)
  }

  removeLogo(): Promise<App.Data.BrandingData> {
    return this.client.delete(`${this.basePath}/logo`)
  }
  // kit:methods
}
