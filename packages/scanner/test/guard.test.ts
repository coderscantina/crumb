/**
 * The guard behind --public-only: the address rules, Chromium behind the proxy, and requests whose name resolves to
 * a private address, the way a team's domain pointing into the VPC would.
 */
import { afterAll, beforeAll, expect, test } from "bun:test";
import net from "node:net";
import { type Browser, chromium } from "playwright";
import { type Guard, isPublicAddress, startGuard } from "../src/guard.ts";
import { runJob } from "../src/worker.ts";

let browser: Browser;
let guarded: Browser;
let guard: Guard;
let site: ReturnType<typeof Bun.serve>;

beforeAll(async () => {
  site = Bun.serve({ hostname: "127.0.0.1", port: 0, fetch: (request) => new Response(`<title>shop</title>${new URL(request.url).host}`, { headers: { "content-type": "text/html" } }) });
  guard = await startGuard();
  browser = await chromium.launch();
  guarded = await chromium.launch({ proxy: { server: guard.url } });
});

afterAll(async () => {
  await guarded.close();
  await browser.close();
  await guard.close();
  await site.stop(true);
});

test("only public addresses pass", () => {
  for (const address of ["93.184.215.14", "1.1.1.1", "2606:4700:4700::1111", "2a00:1450:4001:82b::200e"]) {
    expect({ address, public: isPublicAddress(address) }).toEqual({ address, public: true });
  }
  for (const address of [
    "10.0.3.7",
    "172.31.255.1",
    "192.168.1.1",
    "127.0.0.1",
    "169.254.169.254",
    "169.254.170.2",
    "100.64.0.1",
    "0.0.0.0",
    "224.0.0.251",
    "255.255.255.255",
    "::1",
    "::",
    "fe80::1",
    "fd00:ec2::254",
    "::ffff:10.0.0.1",
    "::ffff:169.254.169.254",
    "64:ff9b::a9fe:a9fe",
    "not an address",
  ]) {
    expect({ address, public: isPublicAddress(address) }).toEqual({ address, public: false });
  }
});

test("Chromium behind the guard cannot load loopback, by address or by name", async () => {
  const context = await guarded.newContext();
  try {
    const page = await context.newPage();
    for (const url of [`http://127.0.0.1:${site.port}/`, `http://shop.localhost:${site.port}/`]) {
      const response = await page.goto(url);
      expect({ url, status: response?.status() }).toEqual({ url, status: 403 });
      expect(await page.textContent("body")).toContain("not a public address");
    }
    await expect(page.goto(`https://127.0.0.1:${site.port}/`)).rejects.toThrow(/ERR_TUNNEL_CONNECTION_FAILED/);
  } finally {
    await context.close();
  }
});

test("the guard connects to the address it checked, so a name that turns private is refused", async () => {
  let answers = ["93.184.215.14"];
  const rebinding = await startGuard({ lookup: async () => answers });
  try {
    expect(await rebinding.check("shop.example")).toEqual({ addresses: ["93.184.215.14"] });
    answers = ["93.184.215.14", "10.0.3.7"];
    expect(await rebinding.check("shop.example")).toEqual({ refused: expect.stringContaining("10.0.3.7") });
    answers = ["169.254.169.254"];
    expect(await connect(rebinding, "CONNECT shop.example:443 HTTP/1.1\r\nhost: shop.example:443\r\n\r\n")).toStartWith("HTTP/1.1 403");
    expect(await connect(rebinding, "GET http://shop.example/latest/meta-data/ HTTP/1.1\r\nhost: shop.example\r\n\r\n")).toStartWith("HTTP/1.1 403");
  } finally {
    await rebinding.close();
  }
});

test("a dual-stack host is tried over IPv4 first, since the scanner's network may have no IPv6", async () => {
  const dualStack = await startGuard({ lookup: async () => ["2600:9000:20c3:4a00:11:95cb:9440:93a1", "99.84.91.32"] });
  try {
    expect(await dualStack.check("shop.example")).toEqual({ addresses: ["99.84.91.32", "2600:9000:20c3:4a00:11:95cb:9440:93a1"] });
  } finally {
    await dualStack.close();
  }
});

test("allowed requests go through, over plain http and through a tunnel", async () => {
  const open = await startGuard({ lookup: async () => ["127.0.0.1"], allow: () => true });
  const echo = net.createServer((socket) => socket.pipe(socket));
  await new Promise<void>((resolve) => echo.listen(0, "127.0.0.1", resolve));
  const via = await chromium.launch({ proxy: { server: open.url } });
  try {
    const page = await via.newPage();
    const response = await page.goto(`http://shop.example:${site.port}/`);
    expect(response?.status()).toBe(200);
    expect(await page.textContent("body")).toBe(`shop.example:${site.port}`);

    const port = (echo.address() as net.AddressInfo).port;
    expect(await connect(open, `CONNECT shop.example:${port} HTTP/1.1\r\n\r\nping`)).toBe("HTTP/1.1 200 Connection Established\r\n\r\nping");
  } finally {
    await via.close();
    await open.close();
    echo.close();
  }
});

test("a job page on a private address fails with the reason, and nothing is loaded", async () => {
  const result = await runJob(
    browser,
    { job: "j1", project: "p1", configUrl: "http://127.0.0.1/p_p1.js", pages: [`http://127.0.0.1:${site.port}/`], maxPages: 1, passes: ["no-consent"] },
    { guard },
  );
  expect(result.pages).toEqual([]);
  expect(result.errors).toEqual([{ url: `http://127.0.0.1:${site.port}/`, pass: "no-consent", message: expect.stringContaining("not a public address") }]);
});

/** Sends raw bytes to the proxy and answers what came back before it closed or went quiet. */
function connect(guard: Guard, bytes: string): Promise<string> {
  const { port } = new URL(guard.url);
  return new Promise((resolve, reject) => {
    let received = "";
    const socket = net.connect(Number(port), "127.0.0.1", () => socket.write(bytes));
    const done = () => {
      socket.destroy();
      resolve(received);
    };
    socket.on("data", (chunk) => {
      received += chunk.toString();
      if (received.includes("ping")) done();
    });
    socket.on("end", done);
    socket.on("error", reject);
    setTimeout(done, 2000);
  });
}
