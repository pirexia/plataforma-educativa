import { test, expect } from '@playwright/test'
import { RealSession, skipUnlessLocalTarget } from './fixtures/realSession'

/**
 * `CA-E2ECI-62` (#927; #470, `REQ-FAM-UNIT`): freno general de las rutas de `fam_unit` con cookie de sesión y CSRF reales.
 *
 * El nombre lleva `z-` para correr el último de la suite `fam-unit`: deja al administrador sin acceso al módulo hasta un minuto.
 *
 * Solo con `E2E_REAL_API=1`: `npm run test:e2e:real` (suite `fam-unit`, apps/web/scripts/e2e-real-api.sh).
 */
const SLUG = process.env.E2E_TENANT_SLUG ?? 'demo'
const PATHS = ['family-units', 'guardians', 'guardian-links']
/** `config/fam_unit.php` (`rate_limit`): 240 peticiones por minuto, centro y usuario. */
const LIMIT = 240

test.describe('CA-E2ECI-62 (#470, REQ-FAM-UNIT): límite de peticiones del módulo contra la API real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y un centro de pruebas: ejecútalo con `npm run test:e2e:real` (apps/web/scripts/e2e-real-api.sh).',
  )
  skipUnlessLocalTarget()

  test('CA-E2ECI-62 (#470): las rutas del módulo comparten un límite, responden 429 con Retry-After y no frenan a los demás módulos', async () => {
    test.setTimeout(120_000)

    const admin = await RealSession.login(
      SLUG,
      process.env.E2E_ADMIN_EMAIL ?? '',
      process.env.E2E_ADMIN_PASSWORD ?? '',
    )

    try {
      const startedAt = Date.now()
      let sent = 0
      let status = 200

      // El doble del límite: si la ventana que abrieron los specs anteriores caduca a mitad del bucle, el contador vuelve a empezar.
      while (status === 200 && sent <= 2 * LIMIT) {
        status = (await admin.send('GET', `${PATHS[sent % PATHS.length]}?per_page=1`)).status()
        sent++
      }

      expect(status, `${sent} peticiones en ${Date.now() - startedAt} ms (ventana de 60 s)`).toBe(
        429,
      )

      for (const response of [
        ...(await Promise.all(PATHS.map((path) => admin.send('GET', path)))),
        await admin.send('POST', 'family-units', {}),
      ]) {
        expect(response.status(), await response.text()).toBe(429)
        expect(Number(response.headers()['retry-after'])).toBeGreaterThan(0)
        expect((await response.json()).type).toBe('urn:pge:error:too-many-requests')
      }

      await admin.json('GET', 'users?per_page=1', 200)
    } finally {
      await admin.dispose()
    }
  })
})
