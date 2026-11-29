import { BaseResource } from '~/api/resources/base-resource'

/** The expiry and signature a shared report link carries, passed on unchanged. */
export interface ScanReportSignature {
  expires: string
  signature: string
}

/** A finished scan's report behind a signed link; no session needed. */
export class ScanReportsResource extends BaseResource {
  protected basePath = '/api/scan-reports'

  async show(scanId: string, signature: ScanReportSignature): Promise<App.Data.ScanReportData> {
    const response = await this.client.get<{ data: App.Data.ScanReportData }>(this.idPath(scanId), {
      ...signature,
    })
    return response.data
  }
}
