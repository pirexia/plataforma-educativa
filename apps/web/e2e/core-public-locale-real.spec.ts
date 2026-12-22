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
})
