import { test, expect } from '@playwright/test'

/**
 * Idioma de las pantallas públicas contra la API real (`GET /tenant/branding` del centro de pruebas, sin sesión):
 *
 * - `CA-UI-014` (`RN-UI-15`, #674): la resolución automática aplica el idioma pero no guarda `plataforma.locale`.
 * - `CA-AUTH-063` (#676): con el almacenamiento del navegador bloqueado, la SPA arranca y pinta el acceso.
 *
 * Sin accesos: no consume el presupuesto de la suite `core`.
 *
 * Solo con `E2E_REAL_API=1`: `npm run test:e2e:real` (suite `core`, apps/web/scripts/e2e-real-api.sh).
 */
const BASE_URL = process.env.E2E_BASE_URL ?? 'http://demo.plataforma.test:5173'

test.describe('CA-UI-014 / CA-AUTH-063: idioma de las pantallas públicas contra la API real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y un centro de pruebas: ejecútalo con `npm run test:e2e:real` (apps/web/scripts/e2e-real-api.sh).',
  )

  test.use({ baseURL: BASE_URL })

  test('CA-UI-014 (RN-UI-15, #674): entrar sin elegir idioma no escribe plataforma.locale', async ({
    page,
  }) => {
    const branding = page.waitForResponse((r) => r.url().endsWith('/tenant/branding'))

    await page.goto('/entrar')
    expect((await branding).status()).toBe(200)
    // La ilustración solo se pinta con el contexto del centro ya resuelto, y con él el idioma ya aplicado.
    await expect(page.getByTestId('auth-illustration')).toBeAttached()
    // #675: la ilustración sale del empaquetado (nombre con hash en producción) y se sirve.
    const illustration = await page
      .getByTestId('auth-illustration')
      .evaluate((el) => getComputedStyle(el).backgroundImage.slice(5, -2))
    const served = await page.request.get(illustration)
    expect(served.status()).toBe(200)
    expect(served.headers()['content-type']).toContain('image/svg+xml')

    expect(await page.evaluate(() => window.localStorage.getItem('plataforma.locale'))).toBeNull()
  })

  test('CA-AUTH-063 (#676): con el almacenamiento bloqueado la SPA arranca y muestra el acceso', async ({
    page,
  }) => {
    // Solo las claves de la aplicación: el E2E corre sobre el servidor de desarrollo, donde las herramientas de
    // desarrollo de `vue-router` (ausentes en producción) también leen `localStorage` sin protección.
    await page.addInitScript(() => {
      const getItem = Storage.prototype.getItem

      Object.defineProperty(Storage.prototype, 'getItem', {
        value(this: Storage, key: string) {
          if (key.startsWith('plataforma.')) {
            throw new DOMException('blocked', 'SecurityError')
          }

          return getItem.call(this, key)
        },
      })
    })

    await page.goto('/entrar')

    await expect(page.getByLabel(/correo/i)).toBeVisible()
    await expect(page.getByRole('button', { name: /entrar|acceder/i })).toBeVisible()
  })

  test('CA-E2ECI-62 (#817): enviar el acceso antes de tener la cookie CSRF no da 419', async ({
    page,
    context,
  }) => {
    // La cookie tarda: se retienen (sin responderlas nosotros) las peticiones que la traen hasta después del envío. Cualquier
    // respuesta de la API la fija (branding, proveedores de identidad), así que se retienen todas las lecturas.
    let release!: () => void
    const held = new Promise<void>((resolve) => (release = resolve))
    await context.route(/\/api\/v1\//, async (route) => {
      if (route.request().method() === 'GET') {
        await held
      }
      await route.continue()
    })

    await page.goto('/entrar')
    await page.getByLabel(/correo/i).fill('nadie-817@example.com')
    await page
      .getByLabel(/contraseña/i, { exact: false })
      .first()
      .fill('contraseña-equivocada')

    const reply = page.waitForResponse(
      (r) => r.url().endsWith('/auth/session') && r.request().method() === 'POST',
    )
    await page.getByRole('button', { name: /entrar|acceder/i }).click()
    // Margen para que una SPA que no espere la cookie ya hubiera enviado el POST.
    await page.waitForTimeout(500)
    release()

    const response = await reply
    expect(response.status(), 'credencial errónea, no CSRF').not.toBe(419)
    expect((await response.request().allHeaders())['x-xsrf-token']).toBeTruthy()
  })
})
