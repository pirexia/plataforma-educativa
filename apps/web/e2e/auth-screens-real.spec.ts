/* eslint-disable @typescript-eslint/no-explicit-any -- cuerpos JSON de la API real, sin tipar a propósito. */
import { test, expect, type Page } from '@playwright/test'
import { expectNoWcagViolations } from './fixtures/a11y'
import { browserState } from './fixtures/alumReal'
import { watchPage as watch } from './fixtures/pageWatch'
import { syntheticPng } from './fixtures/syntheticPng'
import { RealSession, skipUnlessLocalTarget } from './fixtures/realSession'

/**
 * `REQ-AUTH/funcional.md §7` (#69), contra la API real: `CA-AUTH-060` (las seis pantallas, sin error de consola ni llamada a un
 * host externo), `CA-AUTH-061` (las cinco sin sesión pintan la marca de `GET /tenant/branding`, que no devuelve nada más) y
 * `CA-AUTH-062` (WCAG 2.2 AA y formularios completables solo con teclado). `CA-AUTH-063` está en `core-public-locale-real`; los
 * flujos con enlace de correo, en `core-auth-real` (`CA-E2ECI-35`).
 *
 * Centro propio (suite `auth-pantallas`), porque cambia la marca y gasta accesos. Accesos: 2.
 */
const BASE_URL = process.env.E2E_BASE_URL ?? 'http://demo.plataforma.test:5173'
const SLUG = process.env.E2E_TENANT_SLUG ?? 'demo'
const ADMIN_EMAIL = process.env.E2E_ADMIN_EMAIL ?? ''
const ADMIN_PASSWORD = process.env.E2E_ADMIN_PASSWORD ?? ''

const PUBLIC_ROUTES = [
  '/entrar',
  '/activar/token-inexistente',
  '/recuperar',
  '/restablecer/token-inexistente',
  '/desbloquear/token-inexistente',
]

const BRANDING_KEYS = [
  'active_locales',
  'color_primary',
  'color_secondary',
  'default_locale',
  'favicon_url',
  'login_background_url',
  'logo_url',
  'name',
]

/** Recorre con `Tab` hasta el control enfocado que cumple `name` (rótulo o texto). */
async function tabTo(page: Page, name: RegExp): Promise<void> {
  for (let i = 0; i < 30; i++) {
    await page.keyboard.press('Tab')
    const label = await page.evaluate(() => {
      const el = document.activeElement as HTMLInputElement | null

      return el?.labels?.[0]?.textContent ?? el?.textContent ?? ''
    })

    if (name.test(label.trim())) return
  }

  throw new Error(`con el teclado no se llega a ${name}`)
}

test.describe('CA-AUTH-060/061/062 (REQ-AUTH): las seis pantallas de acceso contra la API real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y un centro de pruebas: ejecútalo con `npm run test:e2e:real` (apps/web/scripts/e2e-real-api.sh).',
  )
  skipUnlessLocalTarget()
  test.describe.configure({ mode: 'serial' })
  test.use({ baseURL: BASE_URL })

  let admin: RealSession

  test.beforeAll(async () => {
    admin = await RealSession.login(SLUG, ADMIN_EMAIL, ADMIN_PASSWORD)
    await admin.json('PATCH', 'tenant/settings', 200, {
      branding: { color_primary: '#7A1F5C', color_secondary: '#FFFFFF' },
    })
    for (const kind of ['logo', 'login-background']) {
      await admin.upload('PUT', `tenant/settings/assets/${kind}`, 200, {
        file: { name: `${kind}.png`, mimeType: 'image/png', buffer: syntheticPng(64, 64) },
      })
    }
  })

  test.afterAll(async () => {
    await admin?.dispose()
  })

  test('CA-AUTH-060 CA-AUTH-061 CA-AUTH-062: las cinco sin sesión pintan la marca del centro, sin errores, hosts externos ni fallos WCAG', async ({
    page,
  }) => {
    const seen = watch(page)

    for (const route of PUBLIC_ROUTES) {
      const reply = page.waitForResponse((r) => r.url().endsWith('/tenant/branding'))
      await page.goto(route)
      const branding = (await (await reply).json()) as Record<string, any>

      expect(Object.keys(branding).sort(), 'GET /tenant/branding no lleva nada más').toEqual(
        BRANDING_KEYS,
      )
      await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
      await expect(page.locator('main header'), route).toContainText(branding.name as string)
      await expect(page.locator('main header img'), route).toHaveAttribute(
        'src',
        new RegExp(new URL(branding.logo_url).pathname),
      )
      await expect(page.getByTestId('auth-center-image'), route).toHaveAttribute(
        'style',
        new RegExp(new URL(branding.login_background_url).pathname),
      )
      expect(
        await page.evaluate(() =>
          document.documentElement.style.getPropertyValue('--brand-primary').trim().toUpperCase(),
        ),
        route,
      ).toBe('#7A1F5C')
      await expectNoWcagViolations(page, route)
    }

    expect(seen.errors).toEqual([])
    expect(seen.external).toEqual([])
  })

  test('CA-AUTH-062: recuperación y acceso se completan solo con el teclado', async ({ page }) => {
    const seen = watch(page)

    await page.goto('/recuperar')
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
    await tabTo(page, /correo/i)
    await page.keyboard.type('nadie@example.com')
    const requested = page.waitForResponse(
      (r) => r.request().method() === 'POST' && /password/.test(r.url()),
    )
    await page.keyboard.press('Enter')
    expect((await requested).status()).toBeLessThan(300)

    await page.goto('/entrar')
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
    await tabTo(page, /correo/i)
    await page.keyboard.type(ADMIN_EMAIL)
    await tabTo(page, /^contraseña/i)
    await page.keyboard.type(ADMIN_PASSWORD)
    await page.keyboard.press('Enter')
    await expect(page).not.toHaveURL(/\/entrar/)

    expect(seen.external).toEqual([])
  })

  test('CA-AUTH-060 CA-AUTH-062: /cuenta/contrasena con sesión, sin errores, hosts externos ni fallos WCAG', async ({
    browser,
  }) => {
    const context = await browser.newContext({
      baseURL: BASE_URL,
      storageState: await browserState(admin),
    })
    const page = await context.newPage()
    const seen = watch(page)

    await page.goto('/cuenta/contrasena')
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
    await expectNoWcagViolations(page, '/cuenta/contrasena')
    expect(seen.errors).toEqual([])
    expect(seen.external).toEqual([])
    await context.close()
  })
})
