import { BaseResource } from '~/api/resources/base-resource'

/**
 * The projects REST endpoints. Live lists and details go through
 * useReactiveQuery instead; this is for posts, uploads and downloads.
 */
export class ProjectsResource extends BaseResource {
  protected basePath = '/api/projects'

  /** Fetches each domain's home page and records whether it loads the pointer file. */
  checkInstall(projectId: string): Promise<App.Data.ProjectData> {
    return this.client.post(`${this.basePath}/${projectId}/install-check`)
  }
  // kit:methods
}
