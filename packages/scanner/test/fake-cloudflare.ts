import type { Browser, BrowserContext, Page } from "playwright";

/**
 * Plays Cloudflare Browser Run's /script endpoint (developers.cloudflare.com/browser-run/script/) with a local
 * browser, so the app's Cloudflare driver can be tested without an account. It follows the documented contract:
 * Bearer auth, `{ code, library, timeout }` with unknown fields refused, `code` a function expression called with
 * `{ page, context, browser, request }`, a session per `/script` call kept until `DELETE /devtools/browser/<id>`,
 * the `cf-browser-session-id` header, and `{ success, result }` or `{ success: false, errors }` bodies.
 * Only the documented shape is known; the real runner was never called from here.
 */
export interface FakeCloudflare {
  /** What the driver uses as its API base, like https://api.cloudflare.com/client/v4. */
  baseUrl: string;
  /** Sessions opened and closed so far. */
  sessions: { opened: number; closed: number; open: number };
  /** Script runs, in arrival order. */
  runs: { session: string; status: number }[];
  stop(): Promise<void>;
}

interface Session {
  context: BrowserContext;
  page: Page;
}

const BODY_FIELDS = new Set(["code", "library", "timeout", "targetId"]);

export function startFakeCloudflare(options: { browser: Browser; accountId: string; token: string }): FakeCloudflare {
  const sessions = new Map<string, Session>();
  const counts = { opened: 0, closed: 0, open: 0 };
  const runs: FakeCloudflare["runs"] = [];
  const base = `/client/v4/accounts/${options.accountId}`;

  const failure = (status: number, message: string) =>
    Response.json({ success: false, errors: [{ code: 2000, message, detail: "" }] }, { status });

  const server = Bun.serve({
    hostname: "127.0.0.1",
    port: 0,
    async fetch(request) {
      const url = new URL(request.url);
      if (request.headers.get("authorization") !== `Bearer ${options.token}`) return failure(401, "Authentication error");

      const close = url.pathname.match(new RegExp(`^${base}/browser-(?:run|rendering)/devtools/browser/([0-9a-f-]+)$`));
      if (request.method === "DELETE" && close) {
        const session = sessions.get(close[1] ?? "");
        if (!session) return failure(404, "Session not found");
        await session.context.close();
        sessions.delete(close[1] ?? "");
        counts.closed++;
        counts.open = sessions.size;
        return Response.json({ success: true, result: null });
      }

      const script = url.pathname.match(new RegExp(`^${base}/browser-(?:run|rendering)/script(?:/([0-9a-f-]+))?$`));
      if (request.method !== "POST" || !script) return failure(404, "Not found");

      const body: unknown = await request.json().catch(() => null);
      if (typeof body !== "object" || body === null) return failure(400, "Invalid request body");
      const fields = body as Record<string, unknown>;
      const unknown = Object.keys(fields).find((field) => !BODY_FIELDS.has(field));
      if (unknown) return failure(400, `an unknown body field: ${unknown}`);
      if (typeof fields.code !== "string" || fields.library !== "playwright") return failure(400, "code and library playwright are required");
      const timeout = typeof fields.timeout === "number" ? Math.min(fields.timeout, 120_000) : 60_000;

      let id = script[1];
      if (id && !sessions.has(id)) return failure(404, "Session not found");
      if (!id) {
        id = crypto.randomUUID();
        const context = await options.browser.newContext();
        sessions.set(id, { context, page: await context.newPage() });
        counts.opened++;
        counts.open = sessions.size;
      }
      const session = sessions.get(id);
      if (!session) return failure(404, "Session not found");

      const headers = { "cf-browser-session-id": id };
      try {
        const run = new Function(`return (${fields.code});`)() as (runner: object) => Promise<unknown>;
        const result = await Promise.race([
          run({ page: session.page, context: session.context, browser: options.browser, request }),
          Bun.sleep(timeout).then(() => {
            throw new TimeoutError();
          }),
        ]);
        runs.push({ session: id, status: 200 });
        return Response.json({ success: true, result: result ?? null }, { headers });
      } catch (error) {
        const status = error instanceof TimeoutError ? 408 : 422;
        runs.push({ session: id, status });
        const response = failure(status, error instanceof Error ? error.message : String(error));
        response.headers.set("cf-browser-session-id", id);
        return response;
      }
    },
  });

  return {
    baseUrl: `http://127.0.0.1:${server.port}/client/v4`,
    sessions: counts,
    runs,
    stop: async () => {
      for (const session of sessions.values()) await session.context.close();
      await server.stop(true);
    },
  };
}

class TimeoutError extends Error {
  override message = "Script exceeded its timeout";
}
