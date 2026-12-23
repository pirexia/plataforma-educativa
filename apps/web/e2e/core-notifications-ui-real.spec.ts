/* eslint-disable @typescript-eslint/no-explicit-any -- cuerpos JSON de la API real, sin tipar a propósito. */
import { execFileSync } from 'node:child_process'
import { expect, test, type Page } from '@playwright/test'
import { resolveContainerRuntime } from '../scripts/container-runtime'
import { browserState, closeAll, pageAs } from './fixtures/alumReal'
import { mailLogMark, mailsSince, waitForMailLink, waitForMails } from './fixtures/mailLog'
import { RealSession, skipUnlessLocalTarget } from './fixtures/realSession'

/**
 * `docs/modulos/REQ-COM/funcional.md §12.7` (`1.19a-2`, `REQ-CORE-007`), `E2E-19a2-1` a `-5`: campana, listado, preferencias,
 * ajustes del centro y traza de entregas por la interfaz contra la API real, con el `worker` real (mailer `log`) y el
 * emisor de prueba `apps/api/tests/Support/e2e-real-notify.php`.
 *
 * Dos accesos en todo el fichero: el administrador del centro («A», sin preferencias propias) y un usuario desechable
 * («B», sin permisos de avisos). Las pantallas reutilizan sus cookies.
 *
 * Solo con `E2E_REAL_API=1`: `npm run test:e2e:real` (suite `core-notificaciones`, apps/web/scripts/e2e-real-api.sh).
 */
const BASE_URL = process.env.E2E_BASE_URL ?? 'http://demo.plataforma.test:5173'
const SLUG = process.env.E2E_TENANT_SLUG ?? 'demo'
const ADMIN_EMAIL = process.env.E2E_ADMIN_EMAIL ?? ''
const ADMIN_PASSWORD = process.env.E2E_ADMIN_PASSWORD ?? ''
const API_CONTAINER = process.env.API_CONTAINER ?? 'plataforma-api'

function emit(email: string, type = 'prueba.aviso', link = '/avisos'): string {
  const output = execFileSync(
    resolveContainerRuntime(),
    [
      'exec',
      '-e',
      'E2E_ALLOW_DESTRUCTIVE=1',
      API_CONTAINER,
      'php',
      'tests/Support/e2e-real-notify.php',
      SLUG,
      email,
      type,
      '',
      link,
    ],
    { encoding: 'utf8', timeout: 60_000 },
  )

  return JSON.parse(output.trim().split('\n').pop() as string).notifications[0] as string
}

test.describe('E2E-19a2 (REQ-CORE-007): campana, preferencias, ajustes y traza contra la API real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real, el worker y un centro de pruebas: `npm run test:e2e:real` (apps/web/scripts/e2e-real-api.sh).',
  )
  skipUnlessLocalTarget()
  test.describe.configure({ mode: 'serial' })
  test.use({ baseURL: BASE_URL })

  let a: RealSession
  let b: RealSession
  let aState: Awaited<ReturnType<typeof browserState>>
  let bState: Awaited<ReturnType<typeof browserState>>
  let bId = ''
  const bEmail = `e2e-campana-${Date.now()}@example.com`
  const bPassword = `Cl@ve-E2E-campana-${Date.now()}-Segura9!`

  const unread = async (session: RealSession): Promise<number> =>
    (await session.json('GET', 'me/notifications/unread-count', 200)).data.count

  const latestDelivery = async (recipient: string): Promise<any> =>
    (await a.json('GET', `notification-deliveries?recipient=${recipient}&channel=email`, 200))
      .data[0]

  const badge = (page: Page) => page.locator('[data-slot="notification-count"]')

  test.beforeAll(async () => {
    a = await RealSession.login(SLUG, ADMIN_EMAIL, ADMIN_PASSWORD)
    await a.json('PATCH', 'tenant/settings', 200, {
      regional: { active_locales: ['es-ES', 'de'] },
    })

    const mark = await mailLogMark()
    const user = await a.json('POST', 'users', 201, {
      email: bEmail,
      person: { given_name: 'FicticiaCampana', family_name_1: 'Pruebas' },
      send_invitation: true,
    })
    bId = user.public_id as string
    const link = await waitForMailLink(mark, bEmail, 'activar')
    await RealSession.redeemInvitation(SLUG, link.split('/').pop() as string, bPassword)
    b = await RealSession.login(SLUG, bEmail, bPassword)
    await b.json('PATCH', 'me', 200, { person: { locale: 'es-ES' } })

    aState = await browserState(a)
    bState = await browserState(b)
  })

  test.afterEach(async () => {
    await closeAll()
  })

  test.afterAll(async () => {
    try {
      await a?.json('PUT', 'notification-settings', 200, { defaults: [] })

      if (bId !== '') {
        await a.send('DELETE', `users/${bId}`)
      }
    } finally {
      await a?.dispose()
      await b?.dispose()
    }
  })

  test('E2E-19a2-1: la campana cuenta, sondea, se marca leído y se sigue el enlace', async ({
    browser,
  }) => {
    const mark = await mailLogMark()
    const first = emit(bEmail)
    const second = emit(bEmail, 'prueba.urgente', '/cuenta/perfil')

    const page = await pageAs(browser, bState)
    await page.clock.install()
    await page.goto('/')
    await expect(badge(page)).toHaveText('2')

    // Sondeo cada 60 s sin recargar ni navegar.
    const third = emit(bEmail)
    await page.clock.fastForward(61_000)
    await expect(badge(page)).toHaveText('3')

    await page.locator('[data-slot="notification-bell"]').click()
    await page.waitForURL('**/avisos')
    await expect(page.locator(`[data-notification="${third}"]`)).toBeVisible()

    await page.locator(`[data-notification="${first}"] [data-action="mark-read"]`).click()
    await expect(
      page.locator(`[data-notification="${first}"] [data-action="mark-read"]`),
    ).toHaveCount(0)
    await expect(badge(page)).toHaveText('2')

    await page.locator(`[data-notification="${second}"] [data-action="open"]`).click()
    await page.waitForURL('**/cuenta/perfil')
    await expect(badge(page)).toHaveText('1')
    expect(await unread(b)).toBe(1)

    await page.locator('[data-slot="notification-bell"]').click()
    await page.locator('[data-action="mark-all"]').click()
    await expect(badge(page)).toHaveCount(0)
    expect(await unread(b)).toBe(0)
    await waitForMails(mark, bEmail, 3)
  })

  test('E2E-19a2-2: sin correo de servicio educativo no llega y la traza dice «preferencia»; las fijas no se cambian', async ({
    browser,
  }) => {
    const page = await pageAs(browser, bState)
    await page.goto('/cuenta/avisos')

    for (const category of ['seguridad_cuenta', 'urgente']) {
      const box = page.locator(`#preference-${category}-email`)
      await expect(box).toBeChecked()
      await expect(box).toBeDisabled()
    }

    const box = page.locator('#preference-servicio_educativo-email')
    await expect(box).toBeChecked()
    await box.click()
    await page.locator('[data-action="save"]').click()
    await expect(
      page.getByRole('status').filter({ hasText: 'Preferencias guardadas.' }),
    ).toBeVisible()

    await page.reload()
    await expect(box).not.toBeChecked()

    // WCAG 1.4.10: a 320 px, sin desplazamiento horizontal (la campana cabe junto a la cuenta).
    for (const path of ['/cuenta/avisos', '/avisos']) {
      await page.setViewportSize({ width: 320, height: 640 })
      await page.goto(path)
      await expect(page.locator('[data-slot="notification-bell"]')).toBeVisible()
      await expect
        .poll(() => page.evaluate(() => document.documentElement.scrollWidth))
        .toBeLessThanOrEqual(320)
    }

    const mark = await mailLogMark()
    emit(bEmail)
    // Centinela en la misma cola (`notify`, en orden) y a otro destinatario sin preferencias: cuando llega, ya habría salido el de B.
    emit(ADMIN_EMAIL)
    await waitForMails(mark, ADMIN_EMAIL, 1)

    expect(await mailsSince(mark, bEmail)).toHaveLength(0)
    expect(await latestDelivery(bId)).toMatchObject({
      status: 'omitido',
      skip_reason: 'preferencia',
    })
  })

  test('E2E-19a2-3: el valor por defecto del centro afecta a quien no eligió y no a quien sí', async ({
    browser,
  }) => {
    // B elige activarlo: preferencia propia. A no ha elegido nada.
    const mine = await pageAs(browser, bState)
    await mine.goto('/cuenta/avisos')
    await mine.locator('#preference-servicio_educativo-email').click()
    await mine.locator('[data-action="save"]').click()
    await expect(
      mine.getByRole('status').filter({ hasText: 'Preferencias guardadas.' }),
    ).toBeVisible()

    const admin = await pageAs(browser, aState)
    await admin.goto('/administracion/avisos')
    const box = admin.locator('#default-servicio_educativo-email')
    await expect(box).toBeChecked()
    await box.click()
    await admin.locator('[data-action="save"]').click()
    await expect(admin.getByRole('status').filter({ hasText: 'Cambios guardados.' })).toBeVisible()

    const mark = await mailLogMark()
    emit(ADMIN_EMAIL)
    emit(bEmail)
    await waitForMails(mark, bEmail, 1)

    expect(await mailsSince(mark, ADMIN_EMAIL)).toHaveLength(0)
    const aId = (await a.json('GET', 'me', 200)).public_id as string
    expect(await latestDelivery(aId)).toMatchObject({
      status: 'omitido',
      skip_reason: 'preferencia',
    })

    await a.json('PUT', 'notification-settings', 200, { defaults: [] })
  })

  test('E2E-19a2-4: traza con destino enmascarado; sin permiso, ni menú ni acceso (403)', async ({
    browser,
  }) => {
    const admin = await pageAs(browser, aState)
    await admin.goto('/')
    await admin.getByRole('link', { name: 'Entregas de avisos' }).click()
    await admin.waitForURL('**/administracion/avisos/entregas')
    await expect(admin.getByRole('table')).toContainText('***')
    await expect(admin.getByRole('table')).toContainText('preferencia')
    await expect(admin.locator('main')).not.toContainText(bEmail)

    const own = await pageAs(browser, bState)
    await own.goto('/')
    await expect(own.locator('[data-slot="notification-bell"]')).toBeVisible()
    await expect(own.getByRole('link', { name: 'Preferencias de avisos' })).toBeVisible()
    await expect(own.getByRole('link', { name: 'Entregas de avisos' })).toHaveCount(0)
    await expect(own.getByRole('link', { name: 'Avisos del centro' })).toHaveCount(0)

    for (const path of ['/administracion/avisos/entregas', '/administracion/avisos']) {
      await own.goto(path)
      await expect(own.locator('main [role="alert"]')).toContainText('Sin acceso')
    }

    for (const path of ['notification-deliveries', 'notification-settings']) {
      expect((await b.send('GET', path)).status(), path).toBe(403)
    }
  })

  test('E2E-19a2-5: cambiar de idioma traduce los avisos que ya existían', async ({ browser }) => {
    const id = emit(bEmail)

    const page = await pageAs(browser, bState)
    await page.goto('/avisos')
    const row = page.locator(`[data-notification="${id}"]`)
    await expect(row).toContainText('Aviso de prueba E2E')

    await page.getByRole('button', { name: 'Menú de usuario' }).click()
    await page.getByRole('menuitemradio', { name: 'Deutsch' }).click()

    await expect(row).toContainText('Testmitteilung E2E')
    await expect(row).not.toContainText('Aviso de prueba')
  })
})
