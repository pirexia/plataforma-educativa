/* eslint-disable @typescript-eslint/no-explicit-any -- cuerpos JSON de la API real, sin tipar a propósito (mismo criterio que fixtures/realSession.ts). */
import { test, expect, type Browser, type Page } from '@playwright/test'
import { execFileSync } from 'node:child_process'
import { resolveContainerRuntime } from '../scripts/container-runtime'
import { RealSession, skipUnlessLocalTarget } from './fixtures/realSession'
import { browserState, pageAs, closeAll } from './fixtures/alumReal'

/**
 * `CA-E2ECI-62` (#927): arreglos del PR #929 que solo tenían Pest y Vitest, contra la API real.
 *
 * - #490 y #318 (`REQ-CORE-005`): el registro de auditoría se filtra por un módulo distinto de `core`.
 * - #619 (`CA-CORE-190`): con la SPA por https no se ofrece una descarga por http; por http (desarrollo), sí.
 * - #334 (`CA-CORE-092`): un 401 al cargar «Mis sesiones» o el SSO lleva a `/entrar` conservando el destino.
 * - #277 (`REQ-CORE-005`): el enlace de descarga lleva `rel="noreferrer noopener"`.
 * - #296 (`REQ-CORE-005`) y #117 (`REQ-AUTH-003`): 429 de las exportaciones y de `/mfa-exemptions`.
 *
 * Se añaden las cabeceras de seguridad de la API (#704) y el 404 de un centro inexistente con la sesión abierta (#1075).
 *
 * `CA-CORE-300` (#258): el `404` por identificador queda en el log de la API con su `request_id`.
 *
 * El nombre empieza por `z-` para correr el último de la suite: agota los límites POR HORA del administrador, que otros specs de `core`
 * también consumen. Los tests de límites van al final del fichero por lo mismo. Un solo acceso.
 *
 * Solo con `E2E_REAL_API=1`: `npm run test:e2e:real` (suite `core`, apps/web/scripts/e2e-real-api.sh).
 */
const SLUG = process.env.E2E_TENANT_SLUG ?? 'demo'
const BASE_URL = process.env.E2E_BASE_URL ?? 'http://demo.plataforma.test:5173'
const API_ORIGIN = `http://${new URL(BASE_URL).hostname}:8000`
const HTTPS_ORIGIN = `https://${new URL(BASE_URL).hostname}`
const DANIEL_EMAIL = 'e2e-docente@example.com'
const UNKNOWN_ID = '01ARZ3NDEKTSV4RRFFQ69G5FAV'
/** `config/core.php` (`export_rate_limit`) y `config/auth-local.php` (`mfa_exemption_admin`). */
const EXPORT_LIMIT = 10
const MFA_EXEMPTION_LIMIT = 60

test.describe('CA-E2ECI-62 (#927): auditoría por módulo, descarga segura, 401 de carga y límites contra la API real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y un centro de pruebas: ejecútalo con `npm run test:e2e:real` (apps/web/scripts/e2e-real-api.sh).',
  )
  skipUnlessLocalTarget()

  let admin: RealSession
  let adminState: Awaited<ReturnType<typeof browserState>>

  test.beforeAll(async () => {
    admin = await RealSession.login(
      SLUG,
      process.env.E2E_ADMIN_EMAIL ?? '',
      process.env.E2E_ADMIN_PASSWORD ?? '',
    )
    adminState = await browserState(admin)
  })

  test.afterAll(async () => {
    await closeAll()
    await admin?.dispose()
  })

  async function openAudit(page: Page, origin = ''): Promise<void> {
    await page.goto(`${origin}/administracion/auditoria`)
    await expect(
      page.getByRole('heading', { level: 1, name: 'Registro de auditoría' }),
    ).toBeVisible()
  }

  test('CA-E2ECI-62 (#490, #318, REQ-CORE-005): el filtro «Módulo» encuentra una exención de MFA en «Acceso y seguridad» y no en «Centro y usuarios»', async ({
    browser,
  }) => {
    const users = (await admin.json('GET', `users?q=${encodeURIComponent(DANIEL_EMAIL)}`, 200)).data
    const daniel = users.find((user: any) => user.email === DANIEL_EMAIL)

    expect(daniel, 'Daniel Docente sintético del setup').toBeTruthy()

    const exemption = await admin.json('POST', 'mfa-exemptions', 201, {
      user: daniel.public_id,
      reason: 'Exención de prueba E2E con datos sintéticos.',
      expires_at: new Date(Date.now() + 5 * 86_400_000).toISOString(),
    })
    const publicId = exemption.public_id as string

    try {
      const page = await pageAs(browser, adminState)

      await openAudit(page)
      await page.getByRole('button', { name: 'Columnas', exact: true }).click()
      await page.getByRole('menuitemcheckbox', { name: 'Identificador' }).click()
      await page.keyboard.press('Escape')

      const filterBy = async (module: string, label: string): Promise<any[]> => {
        const listed = page.waitForResponse((response) => {
          const { pathname, search } = new URL(response.url())

          return (
            pathname.endsWith('/audit-logs') && decodeURIComponent(search).includes(`=${module}`)
          )
        })

        await page.getByRole('button', { name: /^Módulo/ }).click()
        await page.getByRole('menuitemcheckbox', { name: label, exact: true }).click()
        await page.keyboard.press('Escape')

        const response = await listed

        expect(response.status()).toBe(200)

        return (await response.json()).data
      }

      const auth = await filterBy('auth', 'Acceso y seguridad')

      expect(auth.map((log) => log.auditable_public_id)).toContain(publicId)
      expect(auth.some((log) => ['user', 'person', 'role'].includes(log.auditable_type))).toBe(
        false,
      )
      await expect(page.getByRole('cell', { name: publicId }).first()).toBeVisible()

      // Otro módulo, en una página nueva: la misma fila no aparece.
      await openAudit(page)
      const core = await filterBy('core', 'Centro y usuarios')

      expect(core.length).toBeGreaterThan(0)
      expect(core.map((log) => log.auditable_public_id)).not.toContain(publicId)
    } finally {
      await admin.send('DELETE', `mfa-exemptions/${publicId}`)
    }
  })

  test('CA-CORE-300 (#258, REQ-CORE-008, INV-013): un 404 por identificador queda en el log de la API con su request_id', async () => {
    const response = await admin.send('GET', `users/${UNKNOWN_ID}`)

    expect(response.status()).toBe(404)

    const requestId = response.headers()['x-request-id']

    expect(requestId).toMatch(/^[0-9A-HJKMNP-TV-Z]{26}$/i)

    const line = execFileSync(
      resolveContainerRuntime(),
      [
        'exec',
        process.env.API_CONTAINER ?? 'plataforma-api',
        'grep',
        '-h',
        requestId,
        'storage/logs/laravel.log',
      ],
      { encoding: 'utf8', timeout: 60_000 },
    )

    expect(line).toContain('Recurso no encontrado por identificador')
    expect(line).toContain(UNKNOWN_ID)
  })

  test('CA-E2ECI-62 (#704, #1075, RSEC-OWASP-005, INV-001): la API manda las cabeceras de seguridad y un centro inexistente es 404 con la sesión abierta', async () => {
    const expected = {
      'x-content-type-options': 'nosniff',
      'x-frame-options': 'DENY',
      'referrer-policy': 'no-referrer',
      'content-security-policy': "default-src 'none'; frame-ancestors 'none'",
    }
    const found = await admin.send('GET', 'me')
    const missing = await admin.send('GET', `users/${UNKNOWN_ID}`)
    // #1075: las mismas cookies contra un centro que no existe respondían 500 al guardar la sesión.
    const nowhere = await admin.send('GET', 'me', undefined, {
      Host: `no-existe-e2e.${new URL(BASE_URL).hostname.split('.').slice(1).join('.')}:8000`,
    })

    expect(found.status()).toBe(200)
    expect(missing.status()).toBe(404)
    expect(nowhere.status(), await nowhere.text()).toBe(404)

    for (const response of [found, missing, nowhere]) {
      expect(response.headers()).toMatchObject(expected)
    }
  })

  /**
   * La SPA servida por https, como en producción tras el proxy TLS: `https://<centro>` entrega la SPA de desarrollo y `/api/v1` reenvía a
   * la API real. De las respuestas solo se cambia `VITE_API_URL` en el código servido; las de la API llegan intactas.
   */
  async function httpsPage(browser: Browser): Promise<Page> {
    const page = await pageAs(browser, adminState)

    await page.context().route(`${HTTPS_ORIGIN}/**`, async (route) => {
      const { pathname, search } = new URL(route.request().url())
      const isApi = pathname.startsWith('/api/')
      const response = await route.fetch({
        url: `${isApi ? API_ORIGIN : BASE_URL}${pathname}${search}`,
      })

      if (isApi || !(response.headers()['content-type'] ?? '').includes('javascript')) {
        return route.fulfill({ response })
      }

      return route.fulfill({
        response,
        body: (await response.text()).replaceAll(`${API_ORIGIN}/api/v1`, `${HTTPS_ORIGIN}/api/v1`),
      })
    })

    return page
  }

  /** Exporta la auditoría por pantalla y devuelve la respuesta real (con `download_url`) que recibe la SPA cuando el trabajo termina. */
  async function exportFromScreen(
    page: Page,
  ): Promise<{ public_id: string; download_url: string }> {
    const completed = page.waitForResponse(
      (response) => response.url().includes('/data-exports/') && response.status() === 200,
      { timeout: 60_000 },
    )

    await page.getByRole('button', { name: 'Exportar' }).click()

    const body = await (await completed).json()

    expect(body.status).toBe('completada')

    return body
  }

  test('CA-E2ECI-62 (#619, CA-CORE-190): la descarga por http se ofrece con la SPA por http y se rechaza con la SPA por https', async ({
    browser,
  }) => {
    test.setTimeout(150_000)

    const plain = await pageAs(browser, adminState)

    await openAudit(plain)
    const exported = await exportFromScreen(plain)
    const plainUrl = exported.download_url

    // INV-003 (#295): la entrega del enlace queda auditada como lectura.
    const reads = await admin.json(
      'GET',
      'audit-logs?event=read&auditable_type=data_export&limit=100',
      200,
    )

    expect(reads.data.map((log: any) => log.auditable_public_id)).toContain(exported.public_id)

    expect(plainUrl).toMatch(/^http:\/\//)
    await expect(plain.getByRole('link', { name: 'Descargar exportación' })).toHaveAttribute(
      'href',
      plainUrl,
    )
    // #277: el enlace firmado no filtra la URL de la SPA al almacén.
    await expect(plain.getByRole('link', { name: 'Descargar exportación' })).toHaveAttribute(
      'rel',
      'noreferrer noopener',
    )

    const secure = await httpsPage(browser)

    await openAudit(secure, HTTPS_ORIGIN)
    expect(await secure.evaluate(() => window.location.protocol)).toBe('https:')
    expect((await exportFromScreen(secure)).download_url).toMatch(/^http:\/\//)
    await expect(
      secure.getByText('No se ha podido comprobar el estado de la exportación.'),
    ).toBeVisible()
    await expect(secure.getByRole('link', { name: 'Descargar exportación' })).toHaveCount(0)
  })

  // Desde #334 las dos vistas no navegan: `apiFetch` es la única vía, y estos tests fallan si se rompe. La navegación duplicada de antes
  // no se distingue desde el navegador (`vue-router` cancela la primera); que la vista no navega lo fijan sus specs de Vitest.
  for (const { path, endpoint, open } of [
    {
      path: '/cuenta/sesiones',
      endpoint: '/api/v1/auth/sessions',
      open: async (page: Page): Promise<void> => {
        await page.getByRole('button', { name: /Menú de usuario/ }).click()
        await page.getByRole('menuitem', { name: 'Sesiones abiertas' }).click()
      },
    },
    {
      path: '/administracion/sso',
      endpoint: '/api/v1/identity-providers',
      open: async (page: Page): Promise<void> =>
        page
          .getByRole('navigation', { name: 'Navegación principal', exact: true })
          .locator('a[href="/administracion/sso"]')
          .click(),
    },
  ]) {
    test(`CA-E2ECI-62 (#334, CA-CORE-092): sin sesión válida, abrir ${path} da 401 y lleva a /entrar conservando el destino`, async ({
      browser,
    }) => {
      const page = await pageAs(browser, adminState)

      await openAudit(page)
      await page.waitForLoadState('networkidle')
      // La sesión se pierde con la SPA ya abierta y sin cargas en curso: el 401 lo devuelve la API real a la carga de la pantalla, no el arranque.
      await page.context().clearCookies()

      const denied = page.waitForResponse(
        (response) =>
          new URL(response.url()).pathname === endpoint && response.request().method() === 'GET',
      )

      await open(page)
      expect((await denied).status()).toBe(401)
      await expect(page.getByLabel(/correo/i)).toBeVisible()
      await page.waitForLoadState('networkidle')

      const url = new URL(page.url())

      expect(url.pathname).toBe('/entrar')
      expect(url.searchParams.get('redirect')).toBe(path)
    })
  }

  test('CA-E2ECI-62 (#296, REQ-CORE-005): agotado el límite de exportaciones, la API responde 429 con Retry-After y la pantalla avisa', async ({
    browser,
  }) => {
    let limited = await admin.send('POST', 'audit-logs/exports', { format: 'csv' })

    for (let sent = 1; limited.status() === 202 && sent <= EXPORT_LIMIT; sent++) {
      limited = await admin.send('POST', 'audit-logs/exports', { format: 'csv' })
    }

    expect(limited.status(), await limited.text()).toBe(429)
    expect(Number(limited.headers()['retry-after'])).toBeGreaterThan(0)
    expect((await limited.json()).type).toBe('urn:pge:error:too-many-requests')

    const page = await pageAs(browser, adminState)

    await openAudit(page)

    // #945: la pantalla enseña el `detail` del 429 (motivo y espera), no un fallo genérico.
    const rejected = page.waitForResponse(
      (response) =>
        response.url().includes('/audit-logs/exports') && response.request().method() === 'POST',
    )

    await page.getByRole('button', { name: 'Exportar' }).click()

    expect((await rejected).status()).toBe(429)
    const { detail } = (await (await rejected).json()) as { detail: string }
    expect(detail).toMatch(/límite/)
    await expect(page.getByRole('alert')).toContainText(detail)

    // Un cubo por exportación: la de usuarios sigue disponible.
    await admin.json('POST', 'users/exports', 202, { format: 'csv' })
  })

  test('CA-E2ECI-62 (#117, REQ-AUTH-003): las tres rutas de /mfa-exemptions comparten un límite y responden 429 con Retry-After', async () => {
    let limited = await admin.send('GET', 'mfa-exemptions?per_page=1')

    for (let sent = 1; limited.status() === 200 && sent <= MFA_EXEMPTION_LIMIT; sent++) {
      limited = await admin.send('GET', 'mfa-exemptions?per_page=1')
    }

    for (const response of [
      limited,
      await admin.send('POST', 'mfa-exemptions', {
        user: UNKNOWN_ID,
        reason: 'Petición de prueba E2E por encima del límite.',
        expires_at: new Date(Date.now() + 5 * 86_400_000).toISOString(),
      }),
      await admin.send('DELETE', `mfa-exemptions/${UNKNOWN_ID}`),
    ]) {
      expect(response.status(), await response.text()).toBe(429)
      expect(Number(response.headers()['retry-after'])).toBeGreaterThan(0)
    }

    // No es un límite global: el resto de la API sigue respondiendo a la misma sesión.
    await admin.json('GET', 'users?per_page=1', 200)
  })
})
