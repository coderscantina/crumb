/**
 * The rules in deploy/aws/app.yaml and ci.yaml that are easy to break in a later edit: the scanner's network and
 * permissions, secrets as references only, one environment for every app task, and a deploy role that only main
 * can assume.
 *
 *   bun test deploy/aws
 */
import { expect, test } from 'bun:test'
import net from 'node:net'

import { isPublicAddress } from '../../../packages/scanner/src/guard.ts'

type Properties = Record<string, unknown>
interface Template {
  Parameters: Record<string, { Default?: unknown }>
  Resources: Record<string, { Type: string; Properties: Properties }>
}

const load = async (name: string) =>
  Bun.YAML.parse(await Bun.file(new URL(`../${name}`, import.meta.url)).text()) as Template
const app = await load('app.yaml')
const ci = await load('ci.yaml')

interface Container {
  Name: string
  Command: string[]
  Environment?: Array<{ Name: string; Value: unknown }>
  Secrets?: unknown[]
  HealthCheck?: { Command: string[] }
}
function containers(task: string): Container[] {
  const definitions = app.Resources[task]?.Properties.ContainerDefinitions as
    | Container[]
    | undefined
  if (!definitions?.[0]) throw new Error(`${task} has no container`)
  return definitions
}
const container = (task: string) => containers(task)[0] as Container
// Every container that runs the app image, in the order web, horizon, scheduler, setup.
const appContainers = () => ['WebTask', 'WorkerTask', 'SetupTask'].flatMap(containers)

test('the scanner reaches public addresses on 443 and nothing else', () => {
  const rules = app.Resources.ScannerSecurityGroup?.Properties.SecurityGroupEgress as Array<{
    IpProtocol: string
    FromPort: number
    ToPort: number
    CidrIp: string
  }>
  expect(
    new Set(rules.map(({ IpProtocol, FromPort, ToPort }) => `${IpProtocol}/${FromPort}-${ToPort}`))
  ).toEqual(new Set(['tcp/443-443']))
  expect(rules.length).toBeLessThanOrEqual(60)

  const allowed = new net.BlockList()
  for (const { CidrIp } of rules) {
    const [network, prefix] = CidrIp.split('/')
    allowed.addSubnet(network as string, Number(prefix), 'ipv4')
  }
  // No internal range overlaps a rule, checked at both ends of each range. The worker's guard is stricter still
  // (documentation and benchmark ranges, IPv6); this is the outer layer.
  const internal = [
    '0.0.0.0/8',
    '10.0.0.0/8',
    '100.64.0.0/10',
    '127.0.0.0/8',
    '169.254.0.0/16',
    '172.16.0.0/12',
    '192.168.0.0/16',
    '224.0.0.0/3',
  ]
  for (const range of internal) {
    const [network, prefix] = range.split('/')
    const first = ipv4(network as string)
    for (const address of [first, first + 2 ** (32 - Number(prefix)) - 1].map(dotted)) {
      expect({ range, address, allowed: allowed.check(address, 'ipv4') }).toEqual({
        range,
        address,
        allowed: false,
      })
      expect(isPublicAddress(address)).toBe(false)
    }
  }
  for (const address of [
    '1.1.1.1',
    '8.8.8.8',
    '52.95.110.1',
    '93.184.215.14',
    '172.15.0.1',
    '172.32.0.1',
    '192.169.0.1',
    '223.255.255.254',
  ]) {
    expect({ address, allowed: allowed.check(address, 'ipv4') }).toEqual({ address, allowed: true })
  }
})

test('the scanner task has no task role and runs public-only', () => {
  expect(app.Resources.ScannerTask?.Properties.TaskRoleArn).toBeUndefined()
  const scanner = container('ScannerTask')
  expect(scanner.Command).toEqual(['--once'])
  expect(scanner.Environment).toContainEqual({ Name: 'CRUMB_SCANNER_PUBLIC_ONLY', Value: '1' })
  // Fargate has no user namespaces for Chromium's sandbox; the worker keeps its credentials from the browser instead.
  expect(scanner.Environment).toContainEqual({ Name: 'CRUMB_SCANNER_SANDBOX', Value: 'off' })
  const schedule = app.Resources.ScannerSchedule?.Properties.Target as {
    EcsParameters: { NetworkConfiguration: { AwsvpcConfiguration: { SecurityGroups: string[] } } }
  }
  expect(schedule.EcsParameters.NetworkConfiguration.AwsvpcConfiguration.SecurityGroups).toEqual([
    'ScannerSecurityGroup',
  ])
})

// The app runs on nb-clients01's EC2 instances like the client sites, in bridge mode with a dynamic host port. The
// scanner stays on Fargate with a public address and its own security group, apart from the instances' network.
test('services run on the EC2 instances in bridge mode, the scanner on Fargate', () => {
  const services = Object.values(app.Resources).filter(({ Type }) => Type === 'AWS::ECS::Service')
  expect(services).toHaveLength(2)
  for (const { Properties } of services) {
    expect(Properties.LaunchType).toBe('EC2')
    expect(Properties.NetworkConfiguration).toBeUndefined()
  }
  for (const name of ['WebTask', 'WorkerTask', 'SetupTask']) {
    expect(app.Resources[name]?.Properties).toMatchObject({
      RequiresCompatibilities: ['EC2'],
      NetworkMode: 'bridge',
    })
  }
  expect(container('WebTask').PortMappings).toEqual([{ ContainerPort: 8000, HostPort: 0 }])
  for (const name of ['WebTargetGroup', 'ConsentTargetGroup']) {
    expect(app.Resources[name]?.Properties.TargetType).toBe('instance')
  }
  const schedule = app.Resources.ScannerSchedule?.Properties.Target as {
    EcsParameters: Properties
  }
  expect(schedule.EcsParameters.LaunchType).toBe('FARGATE')
  expect(schedule.EcsParameters.NetworkConfiguration).toMatchObject({
    AwsvpcConfiguration: { AssignPublicIp: 'AssignPublicIp' },
  })
  expect(app.Parameters.AssignPublicIp?.Default).toBe('ENABLED')
})

// Horizon and the scheduler share the worker task, so its deploy must stop the old task before the new one starts.
test('the worker service runs exactly one scheduler, also during a deploy', () => {
  expect(containers('WorkerTask').map(({ Name }) => Name)).toEqual(['horizon', 'scheduler'])
  expect(app.Resources.WorkerService?.Properties.DeploymentConfiguration).toMatchObject({
    MinimumHealthyPercent: 0,
    MaximumPercent: 100,
  })
})

test('every long-running container has a health check of its own', () => {
  const checks = ['WebTask', 'WorkerTask']
    .flatMap(containers)
    .map(({ Name, HealthCheck }) => [Name, HealthCheck?.Command.at(-1)])
  expect(checks).toEqual([
    ['app', 'wget -q -O /dev/null http://127.0.0.1:8000/up'],
    ['horizon', 'horizon:status'],
    [
      'scheduler',
      'test -n "$(find /app/storage/framework/schedule-heartbeat -mmin -3 2>/dev/null)"',
    ],
  ])
})

test('web, horizon, scheduler and setup share one environment and differ in their command', () => {
  const tasks = appContainers()
  for (const task of tasks.slice(1)) {
    expect(task.Environment).toEqual(tasks[0]?.Environment)
    expect(task.Secrets).toEqual(tasks[0]?.Secrets)
  }
  expect(tasks.map((task) => task.Command.slice(1, 3).join(' '))).toEqual([
    '/app/artisan octane:frankenphp',
    '/app/artisan horizon',
    '/app/artisan schedule:work',
    '/app/artisan kit:setup',
  ])
  const environment = Object.fromEntries(
    (tasks[0]?.Environment ?? []).map(({ Name, Value }) => [Name, Value])
  )
  expect(environment).toMatchObject({
    CRUMB_HOSTED: 'true',
    CRUMB_MODE: 'full',
    APP_DEBUG: 'false',
    KIT_AUTO_SETUP: 'false',
    CRUMB_PUBLISH_DISK: 'crumb-s3',
    // The bucket's keys under crumb/, the path CloudFront sends to it (edge.yaml).
    CRUMB_S3_ROOT: 'crumb',
    // The load balancer and the CloudFront edges in front of it.
    TRUSTED_PROXIES: '${VpcCidr},${CloudFrontRanges}',
  })
})

// Decision 0025: the internal beta runs without TCF, which needs a real IAB CMP ID. Turning it on is a decision, not an edit.
test('TCF stays off on hosted: no task names CRUMB_TCF_CMP_ID', () => {
  const tasks = [...appContainers(), container('ScannerTask')]
  const names = tasks.flatMap((task) => [
    ...(task.Environment ?? []).map(({ Name }) => Name),
    ...((task.Secrets ?? []) as Array<{ Name?: string }>).map(({ Name }) => Name),
  ])
  expect(names).not.toContain('CRUMB_TCF_CMP_ID')
})

test('secrets are SSM references, never values', () => {
  const text = JSON.stringify(app)
  for (const name of [
    'APP_KEY',
    'DB_PASSWORD',
    'MAIL_PASSWORD',
    'REDIS_PASSWORD',
    'CRUMB_SCANNER_SECRET',
    'CRUMB_SCANNER_TOKEN',
  ]) {
    expect({ name, inEnvironment: text.includes(`"Name":"${name}","Value"`) }).toEqual({
      name,
      inEnvironment: false,
    })
  }
  const secrets = ['WebTask', 'ScannerTask'].flatMap(
    (task) => (container(task).Secrets ?? []) as Array<{ ValueFrom?: string } | unknown[]>
  )
  for (const secret of secrets.filter(
    (secret): secret is { ValueFrom: string } => !Array.isArray(secret)
  )) {
    expect(secret.ValueFrom).toStartWith(
      'arn:aws:ssm:${AWS::Region}:${AWS::AccountId}:parameter${SecretsPrefix}/'
    )
  }
})

test('only a workflow run on main of the crumb repository can assume the deploy role', () => {
  const trust = ci.Resources.DeployRole?.Properties.AssumeRolePolicyDocument as {
    Statement: Array<{ Action: string; Condition: { StringEquals: Record<string, string> } }>
  }
  expect(trust.Statement).toHaveLength(1)
  expect(trust.Statement[0]?.Action).toBe('sts:AssumeRoleWithWebIdentity')
  expect(trust.Statement[0]?.Condition.StringEquals).toEqual({
    'token.actions.githubusercontent.com:aud': 'sts.amazonaws.com',
    'token.actions.githubusercontent.com:sub': 'repo:${Repository}:ref:refs/heads/main',
  })
  expect(JSON.stringify(ci)).not.toContain('AccessKey')
})

function ipv4(address: string): number {
  return address.split('.').reduce((value, part) => value * 256 + Number(part), 0)
}

function dotted(value: number): string {
  return [24, 16, 8, 0].map((shift) => Math.floor(value / 2 ** shift) % 256).join('.')
}
