/**
 * Keeps the scanner's browser on the public internet. A team chooses the domains it scans, and a domain can resolve
 * to anything: the VPC, a LAN, the cloud metadata endpoint. The guard is a forward proxy the browser sends every
 * request through. It resolves each host itself, refuses the request when any address is private, loopback,
 * link-local or otherwise reserved, and connects to the address it checked, so a DNS answer that changes between
 * the check and the connection (rebinding) cannot reach an internal address either.
 *
 * Playwright sends loopback through the proxy as well (it adds `<-loopback>` to Chromium's bypass list), so
 * `localhost` and `127.0.0.1` are refused like any other private target.
 */
import { lookup as dnsLookup } from "node:dns/promises";
import http from "node:http";
import net from "node:net";

/** Addresses the scanner never loads: private, shared, loopback, link-local, documentation, multicast, reserved. */
const reserved = new net.BlockList();
for (const [network, prefix] of [
  ["0.0.0.0", 8],
  ["10.0.0.0", 8],
  ["100.64.0.0", 10],
  ["127.0.0.0", 8],
  ["169.254.0.0", 16],
  ["172.16.0.0", 12],
  ["192.0.0.0", 24],
  ["192.0.2.0", 24],
  ["192.88.99.0", 24],
  ["192.168.0.0", 16],
  ["198.18.0.0", 15],
  ["198.51.100.0", 24],
  ["203.0.113.0", 24],
  ["224.0.0.0", 4],
  ["240.0.0.0", 4],
] as const) {
  reserved.addSubnet(network, prefix, "ipv4");
}
for (const [network, prefix] of [
  ["::", 128],
  ["::1", 128],
  // NAT64 and 6to4 carry an IPv4 address inside, which may be a private one.
  ["64:ff9b::", 96],
  ["64:ff9b:1::", 48],
  ["100::", 64],
  ["2001:db8::", 32],
  ["2002::", 16],
  ["fc00::", 7],
  ["fe80::", 10],
  ["ff00::", 8],
] as const) {
  reserved.addSubnet(network, prefix, "ipv6");
}

/** Whether an address is on the public internet. IPv4-mapped IPv6 addresses are judged by their IPv4 address. */
export function isPublicAddress(address: string): boolean {
  const family = net.isIP(address);
  return family !== 0 && !reserved.check(address, family === 4 ? "ipv4" : "ipv6");
}

export interface GuardOptions {
  /** Resolves a host to all its addresses. Defaults to the system resolver. */
  lookup?: (host: string) => Promise<string[]>;
  /** Which addresses may be loaded. Defaults to public ones. */
  allow?: (address: string) => boolean;
}

export interface Guard {
  /** The proxy to hand the browser, `http://127.0.0.1:<port>`. */
  url: string;
  /**
   * Resolves a host and answers the addresses to connect to, IPv4 first, or why it is refused. Every request through
   * the proxy goes through this; the worker also asks it about a job's pages first, for a clear error.
   */
  check(host: string): Promise<{ addresses: string[] } | { refused: string }>;
  close(): Promise<void>;
}

const systemLookup = async (host: string) => (await dnsLookup(host, { all: true, verbatim: true })).map((entry) => entry.address);

export async function startGuard(options: GuardOptions = {}): Promise<Guard> {
  const lookup = options.lookup ?? systemLookup;
  const allow = options.allow ?? isPublicAddress;

  const check: Guard["check"] = async (host) => {
    const bare = host.replace(/^\[(.*)\]$/, "$1");
    let addresses: string[];
    try {
      addresses = net.isIP(bare) ? [bare] : await lookup(bare);
    } catch {
      return { refused: `${bare} does not resolve` };
    }
    const denied = addresses.find((address) => !allow(address));
    if (denied !== undefined || addresses.length === 0) {
      return { refused: `${bare} resolves to ${denied ?? "nothing"}, which is not a public address; this scanner only loads public sites` };
    }
    // A network without IPv6 (hosted crumb's scanner task) cannot reach a dual-stack site over its first AAAA answer.
    return { addresses: [...addresses].sort((a, b) => net.isIP(a) - net.isIP(b)) };
  };

  const server = http.createServer(async (request, response) => {
    // A plain http:// request in absolute form. https:// arrives as CONNECT below.
    let target: URL;
    try {
      target = new URL(request.url ?? "");
    } catch {
      return response.writeHead(400).end();
    }
    if (target.protocol !== "http:") return response.writeHead(400).end();
    const verdict = await check(target.hostname);
    if ("refused" in verdict) return response.writeHead(403, { "content-type": "text/plain" }).end(verdict.refused);

    let connection: net.Socket;
    try {
      connection = await dial(verdict.addresses, Number(target.port || 80));
    } catch {
      return response.writeHead(502).end();
    }
    const headers = { ...request.headers };
    delete headers["proxy-connection"];
    delete headers["proxy-authorization"];
    const upstream = http.request(
      { createConnection: () => connection, method: request.method, path: `${target.pathname}${target.search}`, headers, setHost: false },
      (answer) => {
        response.writeHead(answer.statusCode ?? 502, answer.headers);
        answer.pipe(response);
      },
    );
    upstream.on("error", () => (response.headersSent ? response.destroy() : response.writeHead(502).end()));
    request.pipe(upstream);
  });

  server.on("connect", async (request: http.IncomingMessage, socket: net.Socket, head: Buffer) => {
    socket.on("error", () => socket.destroy());
    const target = /^(\[[^\]]+\]|[^:]+):(\d+)$/.exec(request.url ?? "");
    if (!target) return socket.end("HTTP/1.1 400 Bad Request\r\n\r\n");
    const verdict = await check(target[1] as string);
    if ("refused" in verdict) return socket.end(`HTTP/1.1 403 Forbidden\r\ncontent-type: text/plain\r\n\r\n${verdict.refused}`);

    let upstream: net.Socket;
    try {
      upstream = await dial(verdict.addresses, Number(target[2]));
    } catch {
      return socket.writable ? socket.end("HTTP/1.1 502 Bad Gateway\r\n\r\n") : socket.destroy();
    }
    upstream.on("error", () => socket.destroy());
    socket.on("close", () => upstream.destroy());
    socket.write("HTTP/1.1 200 Connection Established\r\n\r\n");
    if (head.length > 0) upstream.write(head);
    upstream.pipe(socket);
    socket.pipe(upstream);
  });

  await new Promise<void>((resolve) => server.listen(0, "127.0.0.1", resolve));
  const { port } = server.address() as net.AddressInfo;

  return {
    url: `http://127.0.0.1:${port}`,
    check,
    close: () =>
      new Promise((resolve) => {
        server.close(() => resolve());
        server.closeAllConnections();
      }),
  };
}

/** Connects to the first of the checked addresses that answers, in order. */
async function dial(addresses: string[], port: number): Promise<net.Socket> {
  let failure: unknown = new Error("no address to connect to");
  for (const address of addresses) {
    try {
      return await new Promise<net.Socket>((resolve, reject) => {
        const socket = net.connect({ host: address, port, timeout: 10_000 });
        socket.once("connect", () => resolve(socket.setTimeout(0)));
        socket.once("timeout", () => socket.destroy(new Error(`${address} did not answer`)));
        socket.once("error", reject);
      });
    } catch (error) {
      failure = error;
    }
  }
  throw failure;
}
