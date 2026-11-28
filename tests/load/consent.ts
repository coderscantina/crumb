/**
 * A generated consent workload: beacons, or region lookups, against a running
 * crumb, with latency percentiles. Never real visitor data.
 *
 *   bun tests/load/consent.ts --endpoint https://crumb.example/api/consent \
 *     --keys abc123,def456 [--version 1] [--rate 50 --seconds 60 | --concurrency 16 --requests 5000] \
 *     [--region]
 *
 * --rate sends a fixed number of requests per second, the way visitors
 * arrive; --concurrency keeps that many requests in flight to find the
 * ceiling. Beacons rotate over the project keys and carry a random consent ID,
 * random choices and an X-Forwarded-For from documentation and public ranges,
 * which only counts when the server trusts the load generator as a proxy.
 * --region asks `<endpoint>/region` instead.
 */
import { parseArgs } from 'node:util'

const { values } = parseArgs({
  options: {
    endpoint: { type: 'string' },
    keys: { type: 'string', default: '' },
    version: { type: 'string', default: '1' },
    rate: { type: 'string' },
    seconds: { type: 'string', default: '60' },
    concurrency: { type: 'string' },
    requests: { type: 'string', default: '5000' },
    region: { type: 'boolean', default: false },
  },
})

const endpoint = values.endpoint ?? ''
const keys = values.keys.split(',').filter(Boolean)
if (!endpoint || (!values.region && keys.length === 0)) {
  console.error('Usage: bun tests/load/consent.ts --endpoint <url> --keys <key,…> [options]')
  process.exit(2)
}

const octet = () => Math.floor(Math.random() * 254) + 1
const address = () => `${[23, 81, 193, 8][octet() % 4]}.${octet()}.${octet()}.${octet()}`

let sent = 0
async function one(): Promise<{ ms: number; status: number }> {
  const index = sent++
  const started = performance.now()
  const headers = { 'x-forwarded-for': address() }
  const response = values.region
    ? await fetch(`${endpoint}/region`, { headers })
    : await fetch(endpoint, {
        method: 'POST',
        headers: { ...headers, 'content-type': 'text/plain;charset=UTF-8' },
        body: JSON.stringify({
          project: keys[index % keys.length],
          version: Number(values.version),
          consentId: crypto.randomUUID(),
          choices: {
            functional: Math.random() < 0.7,
            analytics: Math.random() < 0.5,
            marketing: Math.random() < 0.3,
          },
          mode: 'opt-in',
          region: null,
          gpc: false,
          tcString: null,
        }),
      })
  await response.arrayBuffer()
  return { ms: performance.now() - started, status: response.status }
}

const results: { ms: number; status: number }[] = []
const started = performance.now()

if (values.rate) {
  const rate = Number(values.rate)
  const total = rate * Number(values.seconds)
  const pending: Promise<void>[] = []
  for (let i = 0; i < total; i++) {
    const due = started + (i * 1000) / rate
    const wait = due - performance.now()
    if (wait > 0) await Bun.sleep(wait)
    pending.push(one().then((result) => void results.push(result)))
  }
  await Promise.all(pending)
} else {
  const total = Number(values.requests)
  const workers = Array.from({ length: Number(values.concurrency ?? 16) }, async () => {
    while (sent < total) results.push(await one())
  })
  await Promise.all(workers)
}

const seconds = (performance.now() - started) / 1000
const sorted = results.map((result) => result.ms).sort((a, b) => a - b)
const at = (p: number) =>
  sorted[Math.min(sorted.length - 1, Math.ceil((p / 100) * sorted.length) - 1)] ?? 0
const statuses = Object.entries(
  results.reduce<Record<number, number>>((counts, { status }) => {
    counts[status] = (counts[status] ?? 0) + 1
    return counts
  }, {})
)
  .map(([status, count]) => `${status}: ${count}`)
  .join(', ')

console.log(
  [
    `${results.length} requests in ${seconds.toFixed(1)} s (${(results.length / seconds).toFixed(1)}/s)`,
    `statuses ${statuses}`,
    `p50 ${at(50).toFixed(1)} ms · p95 ${at(95).toFixed(1)} ms · p99 ${at(99).toFixed(1)} ms · max ${(sorted.at(-1) ?? 0).toFixed(1)} ms`,
  ].join('\n')
)
