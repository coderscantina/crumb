import { join, normalize } from "node:path";
import type { Config } from "../../runtime/src/contract.ts";
import { deployments, readConfigs, unscannedHosts } from "./fixtures.ts";
import { paths } from "./paths.ts";
import { validator } from "./schema.ts";

/** Builds the versioned project file from a config. Milestone 03 passes one that inlines the real runtime. */
export type Publish = (config: Config) => string;

export interface FixtureServerOptions {
  /** 0 picks a free port. */
  port?: number;
  publish?: Publish;
  /** Extra files served on crumb.localhost by path, such as the runtime's UI chunk. */
  assets?: Record<string, string>;
  /**
   * Plays an edge function that read the CDN's country header: the pointer then answers with the project file
   * itself, prefixed with `self.crumbRegion="<region>";`, instead of redirecting.
   */
  region?: string;
  /** What the control plane's region lookup, GET /api/consent/region, answers. Without it the lookup is a 404. */
  lookupRegion?: string;
  /** How many beacons, counted from the first, the endpoint answers with a 503 instead of recording them. */
  failBeacons?: number;
}

export interface FixtureServer {
  port: number;
  /** Adds the server's port to a port-free fixture URL such as http://shop.localhost/. */
  url(fixtureUrl: string): string;
  /** Beacons received on POST /api/consent, valid or not, in arrival order, with the status they were answered with. */
  beacons: { body: unknown; valid: boolean; status: number }[];
  /** Every request that reached the server, as host and path such as video.localhost/embed/fixture, in arrival order. */
  requests: string[];
  stop(): Promise<void>;
}

export const CRUMB_HOST = "crumb.localhost";

const stubSource = await Bun.file(new URL("./runtime-stub.js", import.meta.url)).text();

export const publishWithStub: Publish = (config) => `self.crumbConfig = ${JSON.stringify(config)};\n${stubSource}`;

/** Versioned project files and runtime chunks never change, so a real install caches them forever. */
const immutable = "public, max-age=31536000, immutable";
const textTypes = /^(text\/|application\/(javascript|json))/;
const isBeacon = validator("Beacon");

/**
 * Serves the fixture sites, their fake third-party vendors and the crumb install on *.localhost hosts.
 * Chromium resolves every *.localhost name to the loopback address, so no hosts file is needed.
 * Fixture files carry port-free URLs; the server adds its port to every http://<name>.localhost/ it serves.
 */
export async function startFixtureServer(options: FixtureServerOptions = {}): Promise<FixtureServer> {
  const configs = await readConfigs();
  const publish = options.publish ?? publishWithStub;
  const beacons: FixtureServer["beacons"] = [];
  const requests: FixtureServer["requests"] = [];
  const byProject = new Map([...configs.values()].map((config) => [config.project, config]));
  const projects = new Map([...deployments, ...unscannedHosts].map((d) => [d.host as string, configs.get(d.config)?.project ?? ""]));

  const server = Bun.serve({
    hostname: "127.0.0.1",
    port: options.port ?? 0,
    async fetch(request): Promise<Response> {
      const url = new URL(request.url);
      requests.push(`${url.hostname}${url.pathname}`);
      const response =
        url.hostname === CRUMB_HOST ? await crumb(request, url) : await staticFile(url, siteRoot(url.hostname), projects.get(url.hostname));
      return withPorts(response, url.port);
    },
  });

  async function crumb(request: Request, url: URL): Promise<Response> {
    if (request.method === "POST" && url.pathname === "/api/consent") {
      const body: unknown = await request.json().catch(() => null);
      const valid = isBeacon(body);
      const status = beacons.length < (options.failBeacons ?? 0) ? 503 : valid ? 204 : 422;
      beacons.push({ body, valid, status });
      return new Response(null, { status, headers: { "access-control-allow-origin": "*" } });
    }
    const pointer = url.pathname.match(/^\/p_([a-z0-9]+)\.js$/);
    const pointed = pointer && byProject.get(pointer[1] ?? "");
    if (pointed && options.region) {
      return new Response(`self.crumbRegion=${JSON.stringify(options.region)};\n${publish(pointed)}`, { headers: { "content-type": "application/javascript" } });
    }
    if (pointed) return new Response(null, { status: 302, headers: { location: `/p_${pointed.project}.v${pointed.version}.js` } });

    const versioned = url.pathname.match(/^\/p_([a-z0-9]+)\.v(\d+)\.js$/);
    const config = versioned && byProject.get(versioned[1] ?? "");
    if (config && String(config.version) === versioned[2]) {
      return new Response(publish(config), { headers: { "content-type": "application/javascript", "cache-control": immutable } });
    }

    const asset = options.assets?.[url.pathname];
    if (asset !== undefined) return new Response(asset, { headers: { "content-type": "application/javascript", "cache-control": immutable } });

    if (url.pathname === "/api/consent/region" && options.lookupRegion) {
      return Response.json({ region: options.lookupRegion }, { headers: { "access-control-allow-origin": "*" } });
    }

    const locale = url.pathname.match(/^\/l\/([a-z0-9]+)\.v(\d+)\/([a-z]{2})\.json$/);
    const name = locale && [...configs].find(([, c]) => c.project === locale[1] && String(c.version) === locale[2])?.[0];
    if (name && locale) {
      const response = await staticFile(new URL(`/${locale[3]}.json`, url), join(paths.fixtures, "locales", name));
      // The runtime fetches locale files cross-origin, so a real install serves them with CORS too.
      response.headers.set("access-control-allow-origin", "*");
      return response;
    }

    return new Response("not found", { status: 404 });
  }

  const port = server.port;
  if (port === undefined) throw new Error("fixture server has no TCP port");

  return {
    port,
    url: (fixtureUrl) => {
      const parsed = new URL(fixtureUrl);
      parsed.port = String(port);
      return parsed.href;
    },
    beacons,
    requests,
    stop: () => server.stop(true),
  };
}

function siteRoot(host: string): string {
  const deployment = [...deployments, ...unscannedHosts].find((d) => d.host === host);
  return deployment ? join(paths.fixtures, "sites", deployment.site) : join(paths.fixtures, "vendors", host);
}

/**
 * Serves <root><path>, <root><path>.html or <root><path>/index.html.
 * Headers come from <root>/_headers.json, keyed by request path, like Netlify's _headers file.
 * {{project}} in HTML is replaced by the deployment's project key.
 */
async function staticFile(url: URL, root: string, project?: string): Promise<Response> {
  const relative = normalize(decodeURIComponent(url.pathname)).replace(/^(\.\.(\/|$))+/, "");
  const candidates = [relative, `${relative}.html`, join(relative, "index.html")].map((path) => join(root, path));
  for (const path of candidates) {
    const file = Bun.file(path);
    if (!path.startsWith(root) || path.includes("_headers") || !(await file.exists())) continue;
    const headers = new Headers({ "content-type": file.type });
    const extra: Record<string, string | string[]> = await Bun.file(join(root, "_headers.json"))
      .json()
      .then((all) => all[url.pathname] ?? {})
      .catch(() => ({}));
    for (const [name, value] of Object.entries(extra)) for (const v of [value].flat()) headers.append(name, v);

    let body = await file.text();
    if (project && file.type.startsWith("text/html")) body = body.replaceAll("{{project}}", project);
    return new Response(body, { headers });
  }
  return new Response("not found", { status: 404 });
}

async function withPorts(response: Response, port: string): Promise<Response> {
  if (!textTypes.test(response.headers.get("content-type") ?? "")) return response;
  const body = (await response.text()).replace(/(\/\/[a-z0-9-]+\.localhost)\//g, `$1:${port}/`);
  return new Response(body, { status: response.status, headers: response.headers });
}

