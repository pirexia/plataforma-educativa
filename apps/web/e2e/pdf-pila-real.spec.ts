/**
 * `pdf-pila-real` (REQ-CORE/servicio-pdf.md §7; REQ-CALIF-002, CA-PDF-006, -008 y -009). El paso `P` no tiene endpoint ni
 * pantalla: se prueba la pila real. Un trabajo de prueba (`Tests\Support\Pdf\PdfPilaRealJob`) en el `worker` genera por el
 * servicio `pdf` y guarda en Garage; la red se comprueba desde dentro de los contenedores. Lo ejecuta
 * `npm run test:e2e:real:pdf`.
 */
import { execFileSync, spawnSync } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { expect, test } from '@playwright/test'

const runtime = process.env.CONTAINER_RUNTIME || process.env.CONTAINER_CLI || 'podman'
const api = process.env.API_CONTAINER || 'plataforma-api'
const worker = process.env.WORKER_CONTAINER || 'plataforma-worker'
const pdf = process.env.PDF_CONTAINER || 'plataforma-pdf'
const slug = process.env.E2E_PDF_SLUG || 'pdfpila'
/** Texto que viaja en el documento (cuerpo, título y nombre de un recurso) y no puede aparecer en ningún registro. */
const marker = `MK${randomBytes(8).toString('hex')}`
const tokens: string[] = []

test.describe.configure({ mode: 'serial' })
test.skip(process.env.E2E_REAL_API !== '1', 'Solo contra la pila real (E2E_REAL_API=1).')
test.setTimeout(180_000)

function run(args: string[]): string {
  return execFileSync(runtime, args, {
    encoding: 'utf8',
    stdio: ['ignore', 'pipe', 'pipe'],
    maxBuffer: 256 * 1024 * 1024,
  })
}

/** Código de salida de una orden dentro de un contenedor (0 = éxito). */
function status(container: string, command: string[]): number {
  try {
    run(['exec', container, ...command])
    return 0
  } catch (error) {
    return (error as { status?: number }).status ?? 1
  }
}

function support(...args: string[]): Record<string, unknown> {
  const out = run([
    'exec',
    '-e',
    'E2E_ALLOW_DESTRUCTIVE=1',
    api,
    'php',
    'tests/Support/e2e-real-pdf.php',
    ...args,
  ])
  return JSON.parse(out.trim().split('\n').pop() as string)
}

function dispatch(kind: 'ok' | 'externo' | 'ping', queue = 'default'): string {
  const token = `t${randomBytes(8).toString('hex')}`
  tokens.push(token)
  support('dispatch', slug, kind, token, marker, queue)
  return token
}

async function result(token: string): Promise<Record<string, unknown>> {
  let last: Record<string, unknown> = {}
  await expect
    .poll(
      () => {
        last = support('result', slug, token)
        return last.status
      },
      {
        timeout: 90_000,
        intervals: [1000],
        message: `el worker no ha procesado el trabajo ${token}`,
      },
    )
    .not.toBe('pending')
  return last
}

/** Conexión TCP desde un contenedor PHP (`api` o `worker`). */
function phpConnect(container: string, host: string, port: number): number {
  return status(container, [
    'php',
    '-r',
    'exit(@fsockopen($argv[1], (int) $argv[2], $e, $m, 3) ? 0 : 1);',
    '--',
    host,
    String(port),
  ])
}

/** Conexión TCP desde el contenedor `pdf` (no trae PHP). */
function pdfConnect(host: string, port: number): number {
  return status(pdf, [
    'python',
    '-c',
    'import socket,sys; socket.create_connection((sys.argv[1], int(sys.argv[2])), 3)',
    host,
    String(port),
  ])
}

function addresses(container: string): string[] {
  const networks = JSON.parse(
    run(['inspect', '-f', '{{json .NetworkSettings.Networks}}', container]),
  )
  return Object.values(networks as Record<string, { IPAddress: string }>)
    .map((n) => n.IPAddress)
    .filter(Boolean)
}

async function waitForPdf(): Promise<void> {
  await expect
    .poll(() => phpConnect(worker, 'plataforma-pdf', 8000), {
      timeout: 60_000,
      intervals: [1000],
    })
    .toBe(0)
}

test.afterAll(() => {
  run(['start', pdf])
  if (tokens.length > 0) support('cleanup', slug, ...tokens)
})

let started = ''

test.beforeAll(() => {
  started = new Date().toISOString()
})

test('CA-PDF-006 (REQ-CALIF-002): el worker genera por pdf y guarda en Garage; un recurso externo falla', async () => {
  await waitForPdf()

  const ok = await result(dispatch('ok'))
  expect(ok).toMatchObject({ status: 'ok', stored_magic: '%PDF-' })
  expect(ok.pages as number).toBeGreaterThanOrEqual(1)
  expect(ok.stored_sha256).toBe(ok.sha256)

  expect(await result(dispatch('externo'))).toMatchObject({
    status: 'failed',
    exception: 'PdfResourceMissing',
  })
})

test('CA-PDF-006 (REQ-CALIF-002): con pdf parado falla como no disponible y el worker sigue con otras colas', async () => {
  run(['stop', pdf])
  try {
    const down = dispatch('ok')
    const other = dispatch('ping', 'core-exports')

    expect(await result(down)).toMatchObject({
      status: 'failed',
      exception: 'PdfRendererUnavailable',
    })
    expect(await result(other)).toMatchObject({ status: 'ok' })
  } finally {
    run(['start', pdf])
  }

  await waitForPdf()
  expect(await result(dispatch('ok'))).toMatchObject({ status: 'ok' })
})

test('CA-PDF-009 (REQ-CALIF-002): el texto del documento no aparece en los registros de pdf ni del worker', () => {
  const logs = (container: string) => {
    const out = spawnSync(runtime, ['logs', '--since', started, container], {
      encoding: 'utf8',
      maxBuffer: 256 * 1024 * 1024,
    })
    expect(out.status).toBe(0)
    return out.stdout + out.stderr
  }
  const pdfLog = logs(pdf)
  const workerLog =
    logs(worker) + run(['exec', worker, 'sh', '-c', 'cat storage/logs/*.log 2>/dev/null || true'])

  // Que haya algo que mirar: las generaciones (correctas y fallidas) han dejado rastro en los dos.
  expect(pdfLog).toContain('"code": "ok"')
  expect(pdfLog).toContain('"code": "resource_missing"')
  expect(workerLog).toContain('PdfPilaRealJob')
  expect(workerLog).toContain('PdfResourceMissing')

  expect(pdfLog).not.toContain(marker)
  expect(workerLog).not.toContain(marker)
})

test('CA-PDF-008 (REQ-CALIF-002): solo el worker alcanza pdf, y pdf no alcanza nada', () => {
  // Control positivo: sin él, una pila rota daría «no alcanzable» en todo.
  expect(phpConnect(worker, 'plataforma-pdf', 8000)).toBe(0)

  expect(phpConnect(api, 'plataforma-pdf', 8000)).not.toBe(0)
  for (const ip of addresses(pdf)) expect(phpConnect(api, ip, 8000)).not.toBe(0)

  for (const [name, port] of [
    ['plataforma-postgres', 5432],
    ['plataforma-redis', 6379],
  ] as const) {
    expect(pdfConnect(name, port)).not.toBe(0)
    for (const ip of addresses(name)) expect(pdfConnect(ip, port)).not.toBe(0)
  }

  // Internet: sin nombre, sin IP y sin ruta por defecto (lo que hace `internal`).
  expect(pdfConnect('example.com', 443)).not.toBe(0)
  expect(pdfConnect('1.1.1.1', 443)).not.toBe(0)
  const defaultRoutes = run(['exec', pdf, 'cat', '/proc/net/route'])
    .split('\n')
    .filter((line) => line.split('\t')[1] === '00000000')
  expect(defaultRoutes).toEqual([])
  expect(run(['network', 'inspect', '-f', '{{.Internal}}', 'plataforma-pdf']).trim()).toBe('true')

  // ADR-078 §6.2, controles 3 a 5: sin secretos ni volúmenes, contenedor mínimo y memoria limitada (§4.1).
  const container = JSON.parse(run(['inspect', pdf]))[0]
  expect(container.Mounts).toEqual([])
  expect(container.Config.User).toBe('10001:10001')
  expect(container.HostConfig.ReadonlyRootfs).toBe(true)
  expect(container.HostConfig.CapDrop.join()).toContain('ALL')
  expect(container.HostConfig.SecurityOpt.join()).toContain('no-new-privileges')
  expect(container.HostConfig.Memory).toBe(512 * 1024 * 1024)
  const secrets = (container.Config.Env as string[]).filter((v) =>
    /^(APP_KEY|DB_|REDIS_|AWS_|GARAGE_|MAIL_)/.test(v),
  )
  expect(secrets).toEqual([])

  // Sin puertos publicados (§4.1) y sin Ghostscript (CA-PDF-004).
  expect(run(['port', pdf]).trim()).toBe('')
  expect(status(pdf, ['sh', '-c', '! command -v gs'])).toBe(0)
})
