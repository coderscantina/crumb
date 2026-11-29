import { ApiClient } from '~/api/client'
import { AccountResource } from '~/api/resources/account'
import { AttachmentsResource } from '~/api/resources/attachments'
import { AuthResource } from '~/api/resources/auth'
import { BrandingsResource } from '~/api/resources/brandings'
import { ConsentRecordsResource } from '~/api/resources/consent-records'
import { HostedResource } from '~/api/resources/hosted'
import { InvitesResource } from '~/api/resources/invites'
import { NotificationsResource } from '~/api/resources/notifications'
import { PeopleResource } from '~/api/resources/people'
import { ProjectsResource } from '~/api/resources/projects'
import { ScanReportsResource } from '~/api/resources/scan-reports'
import { TeamsResource } from '~/api/resources/teams'
import { TranslationsResource } from '~/api/resources/translations'
import { UpgradeResource } from '~/api/resources/upgrade'
import { UsersResource } from '~/api/resources/users'
import { ViewsResource } from '~/api/resources/views'
import { runtimeConfig } from '~/lib/runtime-config'

const client = new ApiClient({ baseURL: runtimeConfig.apiBaseUrl })

/** The REST remainder. Feature data goes through useReactiveQuery/useReactiveMutation. */
export const api = {
  client,
  auth: new AuthResource(client),
  account: new AccountResource(client),
  attachments: new AttachmentsResource(client),
  invites: new InvitesResource(client),
  notifications: new NotificationsResource(client),
  people: new PeopleResource(client),
  users: new UsersResource(client),
  views: new ViewsResource(client),
  teams: new TeamsResource(client),
  projects: new ProjectsResource(client),
  scanReports: new ScanReportsResource(client),
  translations: new TranslationsResource(client),
  consentRecords: new ConsentRecordsResource(client),
  hosted: new HostedResource(client),
  upgrade: new UpgradeResource(client),
  brandings: new BrandingsResource(client),
  // kit:resources
}
