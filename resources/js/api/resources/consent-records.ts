import type { DownloadedFile } from '~/api/client'
import { BaseResource } from '~/api/resources/base-resource'
import type { ExportFormat } from '~/components/ui/data-table'

/** Whose records an export holds: one project's or one client's, optionally narrowed like the records list. */
export type ConsentExportScope = ({ projectId: string } | { clientId: string }) & {
  from?: string
  to?: string
  outcome?: App.Enums.ConsentOutcome
  region?: string
}

/**
 * The consent records REST endpoint. Lookup and stats are reactive queries;
 * the export is a download and so stays REST.
 */
export class ConsentRecordsResource extends BaseResource {
  protected basePath = '/api/consent-records'

  export(scope: ConsentExportScope, format: ExportFormat): Promise<DownloadedFile> {
    const query = Object.fromEntries(Object.entries(scope).filter(([, value]) => value))

    return this.client.download(
      `${this.basePath}/export`,
      { ...query, format },
      `consent-records.${format}`
    )
  }
  // kit:methods
}
