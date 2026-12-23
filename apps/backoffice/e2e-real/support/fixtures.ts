/**
 * Base de los E2E reales del backoffice (`REQ-BO-007`): semilla (`E2E_BO_SEED`, la escribe el guion), escucha de
 * `securitypolicyviolation` en **todos** los tests (`CA-BOUI-003`) y los pasos comunes de acceso, reautenticación y API.
 */
import { execFileSync } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { expect, test as base, type Page } from '@playwright/test'

import { nextCode } from './totp'

export interface Account {
  email: string
  password: string
  totp_secret: string | null
}

export interface Seed {
  admins: Record<string, Account>
  recovery_codes: Record<string, string[]>
  invitation: { email: string; token: string; path: string }
}

export function seed(): Seed {
  const json = process.env.E2E_BO_SEED

  if (!json) {
    throw new Error('Falta E2E_BO_SEED: ejecuta los E2E con `npm run test:e2e:real`.')
  }

  return JSON.parse(json) as Seed
}

export const account = (key: string): Account => seed().admins[key]!

export const test = base.extend<{ cspViolations: string[] }>({
  cspViolations: [
    async ({ context }, use) => {
      const violations: string[] = []

      await context.exposeBinding('__cspViolation', (_source, violation: string) => {
        violations.push(violation)
      })
      await context.addInitScript(() => {
        document.addEventListener('securitypolicyviolation', (event) => {
          const report = (window as unknown as { __cspViolation: (v: string) => void })
            .__cspViolation

          report(`${event.violatedDirective} ${event.blockedURI} ${event.sourceFile ?? ''}`)
        })
      })
      context.on('console', (message) => {
        if (message.text().includes('Content Security Policy')) {
          violations.push(message.text())
        }
      })

      await use(violations)

      expect(violations, 'violaciones de CSP (CA-BOUI-003)').toEqual([])
    },
    { auto: true },
  ],
})

export { expect }

export const uniqueSlug = (prefix = 'e2e-bo') => `${prefix}-${randomBytes(4).toString('hex')}`

export async function fillCredentials(page: Page, who: Account): Promise<void> {
  await page.locator('#login-email').fill(who.email)
  await page.locator('#login-password').fill(who.password)
  await page.getByRole('button', { name: 'Entrar', exact: true }).click()
}

export async function signIn(page: Page, who: Account): Promise<void> {
  await page.goto('/entrar')
  await fillCredentials(page, who)
  await page.locator('#login-code').fill(await nextCode(who.totp_secret!))
  await page.getByRole('button', { name: 'Verificar' }).click()
  await expect(page).toHaveURL(/\/centros/)
  await expect(page.getByRole('heading', { level: 1, name: 'Centros' })).toBeVisible()
}

/** P-06, con el diálogo ya abierto. */
export async function confirmIdentity(page: Page, who: Account): Promise<void> {
  const dialog = page.getByTestId('reauth-dialog')

  await expect(dialog).toBeVisible()
  await dialog.locator('#reauth-password').fill(who.password)
  await dialog.locator('#reauth-code').fill(await nextCode(who.totp_secret!))
  await dialog.getByRole('button', { name: 'Confirmar' }).click()
  await expect(dialog).toBeHidden()
}

export interface NewTenantInput {
  name: string
  slug: string
}

export async function fillTenantForm(page: Page, { name, slug }: NewTenantInput): Promise<void> {
  await page.locator('#tenant-name').fill(name)
  await page.locator('#tenant-slug').fill(slug)
  await page.locator('#tenant-reason').fill('Alta sintética de E2E')
  await page.locator('#tenant-community').selectOption({ index: 1 })
  await page.locator('#tenant-admin-email').fill(`${slug}@example.com`)
  await page.locator('#tenant-admin-given-name').fill('Persona')
  await page.locator('#tenant-admin-family-name').fill('Sintética')
}

export async function signOut(page: Page): Promise<void> {
  await page.getByRole('button', { name: 'Cerrar sesión' }).click()
  await expect(page).toHaveURL(/\/entrar/)
}

/** Alta por la UI (con la sesión ya iniciada) y espera a que el worker la deje `activo`. Devuelve su identificador público. */
export async function createActiveTenant(
  page: Page,
  who: Account,
  input: NewTenantInput,
): Promise<string> {
  await page.goto('/centros/nuevo')
  await fillTenantForm(page, input)
  await page.locator('#tenant-submit').click()

  // La reautenticación solo se pide si la anterior ya no es reciente (p. ej. al dar de alta un segundo centro).
  const dialog = page.getByTestId('reauth-dialog')

  await expect(dialog.or(page.getByTestId('provisioning-state')).first()).toBeVisible()

  if (await dialog.isVisible()) {
    await confirmIdentity(page, who)
  }

  await expect(page.getByTestId('provisioning-state')).toHaveAttribute('data-state', 'completado', {
    timeout: 60_000,
  })

  const { body } = await api(page, 'GET', `/tenants?q=${input.slug}`)

  return (body as { data: { public_id: string; slug: string }[] }).data.find(
    (tenant) => tenant.slug === input.slug,
  )!.public_id
}

export interface ApiReply {
  status: number
  body: Record<string, unknown> | null
}

/** Petición a la API real desde la página (misma cookie y CSRF que la SPA). */
export async function api(
  page: Page,
  method: string,
  path: string,
  body?: unknown,
  headers: Record<string, string> = {},
): Promise<ApiReply> {
  return page.evaluate(
    async ({ method, path, body, headers }) => {
      const xsrf = () => decodeURIComponent(/XSRF-TOKEN=([^;]*)/.exec(document.cookie)?.[1] ?? '')

      if (method !== 'GET' && xsrf() === '') {
        await fetch('/api/platform/v1/csrf-cookie', { headers: { Accept: 'application/json' } })
      }

      const response = await fetch(`/api/platform/v1${path}`, {
        method,
        headers: {
          Accept: 'application/json',
          'X-XSRF-TOKEN': xsrf(),
          ...(body === undefined ? {} : { 'Content-Type': 'application/json' }),
          ...headers,
        },
        body: body === undefined ? undefined : JSON.stringify(body),
      })

      return { status: response.status, body: await response.json().catch(() => null) }
    },
    { method, path, body, headers },
  )
}

/** Estado de cada módulo del centro, leído de la API real. */
export async function moduleStates(page: Page, tenantId: string): Promise<Record<string, string>> {
  const { status, body } = await api(page, 'GET', `/tenants/${tenantId}/modules`)

  expect(status).toBe(200)

  return Object.fromEntries(
    (body as { data: { code: string; state: string }[] }).data.map((row) => [row.code, row.state]),
  )
}

/** Trabajo fallido sintético del centro: no hay vía por API, lo inserta la semilla de plataforma (solo desarrollo y E2E). */
export function insertFailedJob(slug: string): string {
  const output = execFileSync(
    process.env.CONTAINER_RUNTIME!,
    [
      'exec',
      '-e',
      'E2E_ALLOW_DESTRUCTIVE=1',
      process.env.API_CONTAINER!,
      'php',
      'tests/Support/e2e-real-platform.php',
      'failed-job',
      slug,
    ],
    { encoding: 'utf8' },
  )

  return (JSON.parse(output.trim().split('\n').at(-1)!) as { uuid: string }).uuid
}
