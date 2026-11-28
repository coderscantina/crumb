import { BaseResource } from '~/api/resources/base-resource'

/** The teams REST endpoints. */
export class TeamsResource extends BaseResource {
  protected basePath = '/api/teams'

  /** Opens the app in another of the person's teams; refresh `me` afterwards. */
  switch(teamId: string): Promise<App.Data.TeamData> {
    return this.client.post(`${this.basePath}/switch`, { teamId })
  }

  /** Renames the team the app is open in; refresh `me` afterwards. */
  update(payload: Omit<App.Data.TeamData, 'id'>): Promise<App.Data.TeamData> {
    return this.client.post(`${this.basePath}/update`, payload)
  }
  // kit:methods
}
