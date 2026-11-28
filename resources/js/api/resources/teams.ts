import { BaseResource } from '~/api/resources/base-resource'

/** The teams REST endpoints. */
export class TeamsResource extends BaseResource {
  protected basePath = '/api/teams'

  /** Opens the app in another of the person's teams; refresh `me` afterwards. */
  switch(teamId: string): Promise<App.Data.TeamData> {
    return this.client.post(`${this.basePath}/switch`, { teamId })
  }
  // kit:methods
}
