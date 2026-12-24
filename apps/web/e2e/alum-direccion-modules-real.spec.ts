import { test, expect } from '@playwright/test'
import { RealSession, skipUnlessLocalTarget } from './fixtures/realSession'
import { browserState, centreA, closeAll, pageAs } from './fixtures/alumReal'

/**
 * `docs/proceso/e2e-real-ci.md §9.4`, `CA-E2ECI-42b` (`E2E-CI-d5`, fila C-12 de `e2e-real-ci-matriz.md`; `RN-CORE-87`,
 * `REQ-CORE/permisos.md`): el rol `direccion` (`modulo.leer`, sin `modulo.actualizar`) abre `/administracion/modulos` y ve los módulos
 * contratados del centro de pruebas en **solo lectura**, sin ninguna acción de configuración. Cada lectura se contrasta con la API real
 * (`GET /modules`) y la ausencia de escritura, con un `PATCH /module-subscriptions/{id}` que el servidor rechaza con `403` (`INV-002`: la
 * pantalla sin botones no es la seguridad).
 *
 * `direccion` solo existe en el modo `alum` (suite `alum`, el cuello del reparto del CI): un solo test y un solo acceso (`direccion`).
 * La parte de `secretaria` de `CA-E2ECI-42b` va en `curso-secretaria-real.spec.ts` (modo `door`, más barato).
 *
 * Solo con `E2E_REAL_API=1`: `npm run test:e2e:real:alum` (apps/web/scripts/e2e-real-alum.sh).
 */
test.describe('CA-E2ECI-42b (REQ-CORE): módulos contratados en solo lectura para dirección contra la API real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y un centro de pruebas: ejecútalo con `npm run test:e2e:real:alum` (apps/web/scripts/e2e-real-alum.sh).',
  )
  skipUnlessLocalTarget()

  test('CA-E2ECI-42b (C-12): dirección ve los módulos contratados sin acciones de configuración y el servidor rechaza escribirlos', async ({
    browser,
  }) => {
    // El acceso puede tener que esperar el límite de 10 por minuto y centro (`RealSession.login`, hasta 60 s): sin esto caduca (#1063).
    test.setTimeout(120_000)
    const direccion = await RealSession.login(
      centreA.slug,
      centreA.direccionEmail,
      centreA.staffPassword,
    )

    try {
      const page = await pageAs(browser, await browserState(direccion))
      const modules = (await direccion.json('GET', 'modules', 200)).data as Array<{
        public_id: string | null
        module_code: string
        name: string
        enabled: boolean
      }>
      const contracted = modules.filter((module) => module.enabled)

      // El centro de la suite `alum` tiene `alum` y `fam_unit` contratados (setup): la comprobación no es vacua.
      expect(contracted.map((module) => module.module_code)).toEqual(
        expect.arrayContaining(['alum', 'fam_unit']),
      )
      expect(contracted.length).toBeLessThan(modules.length)

      await page.goto('/administracion/modulos')
      await expect(
        page.getByRole('heading', { level: 1, name: 'Módulos contratados' }),
      ).toBeVisible()

      // Las filas son exactamente los módulos contratados de la API (nombre traducido por el servidor).
      await expect
        .poll(
          async () =>
            (await page.locator('tbody tr th').allInnerTexts()).map((text) => text.trim()),
          {
            timeout: 15_000,
          },
        )
        .toEqual(contracted.map((module) => module.name))

      // Solo lectura: ningún control de configuración en la pantalla (`RN-CORE-87`).
      const main = page.getByRole('main')

      await expect(
        main.getByRole('button', {
          name: /configur|ajust|guardar|editar|activar|desactivar|contratar/i,
        }),
      ).toHaveCount(0)
      await expect(main.getByRole('link', { name: /configur|ajust|editar/i })).toHaveCount(0)
      await expect(main.getByRole('switch')).toHaveCount(0)
      await expect(main.getByRole('textbox')).toHaveCount(0)
      await expect(
        main.locator('tbody tr td input, tbody tr td select, tbody tr td textarea'),
      ).toHaveCount(0)

      // INV-002: el servidor tampoco deja escribir los ajustes sin `modulo.actualizar`.
      const target = contracted.find((module) => module.public_id !== null)

      expect(target).toBeDefined()
      expect(
        (
          await direccion.send('PATCH', `module-subscriptions/${target!.public_id}`, {
            settings: {},
          })
        ).status(),
      ).toBe(403)
    } finally {
      await closeAll()
      await direccion.dispose()
    }
  })
})
