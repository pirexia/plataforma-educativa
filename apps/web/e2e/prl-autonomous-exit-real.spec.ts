import { test, expect, type Browser, type BrowserContext, type Page } from '@playwright/test'
import { RealSession } from './fixtures/realSession'
import { browserState } from './fixtures/alumReal'

/**
 * `docs/modulos/REQ-PRL/funcional.md` «Paso `1.14c`» §10, `E2E-1c-2` (`CA-PRL-056`, `CA-PRL-058`, `RN-PRL-26`, `RN-PRL-27`,
 * `REQ-PRL-004`, `REQ-FAM-UNIT-005`): la salida autónoma **en navegador real contra la API real** (cookie de sesión y CSRF reales;
 * datos sintéticos de `REQ-SEED-005`). Secretaría crea la autorización en la ficha de familia; el conserje ve «Puede salir solo»,
 * registra la salida y la ve en el historial; tras retirarla (secretaría, en pantalla), el indicador cambia y el botón desaparece.
 *
 * **Centro y orden** (el navegador solo alcanza el centro A, `VITE_API_URL`): `prl-door-api.spec.ts` cuenta todos los movimientos de
 * A y `prl-door-real.spec.ts` y `prl-z-authorization-real.spec.ts` usan los alumnos 1 a 3 de A, así que este *spec* (1) va el
 * último de `e2e-real-prl.sh` (`--workers=1`, orden de la lista) y (2) usa el alumno 4 de A (`E2E_A_STUDENT_4`, de 11 años, en
 * primaria; el *seed* `door academico` lo crea solo para esto), que ningún otro *spec* toca, y su propia unidad familiar. El
 * texto legal `autorizacion_salida_autonoma` solo lo publica este *spec* en A (índice único por centro y tipo, `E2E-1c-1` usa C).
 *
 * Solo con `E2E_REAL_API=1`: `npm run test:e2e:real:prl` (apps/web/scripts/e2e-real-prl.sh). Los subdominios `*.plataforma.test` se
 * resuelven a loopback con `--host-resolver-rules`. Un acceso por actor (`RealSession.login`, que espera el `Retry-After`) y las
 * pestañas reutilizan su sesión (`browserState`).
 */

const SLUG = process.env.E2E_A_SLUG ?? 'demo'
const BASE_URL = process.env.E2E_BASE_URL ?? `http://${SLUG}.plataforma.test:5173`
const env = (name: string) => process.env[`E2E_A_${name}`] ?? ''

test.use({
  baseURL: BASE_URL,
  launchOptions: { args: ['--host-resolver-rules=MAP *.plataforma.test 127.0.0.1'] },
})

async function openPage(browser: Browser, session: RealSession): Promise<[BrowserContext, Page]> {
  const context = await browser.newContext({
    baseURL: BASE_URL,
    locale: 'es-ES',
    storageState: await browserState(session),
  })

  return [context, await context.newPage()]
}

test.describe
  .serial('E2E-1c-2 (REQ-PRL-004, REQ-FAM-UNIT-005): salida autónoma en pantalla contra la API real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y un centro de pruebas: ejecútalo con `npm run test:e2e:real:prl` (apps/web/scripts/e2e-real-prl.sh).',
  )

  const student = env('STUDENT_4')
  let studentName = ''
  let unit = ''
  let admin: RealSession
  let secretaria: RealSession
  let conserje: RealSession
  const contexts: BrowserContext[] = []

  test.beforeAll(async () => {
    admin = await RealSession.login(SLUG, env('ADMIN_EMAIL'), env('ADMIN_PASSWORD'))
    secretaria = await RealSession.login(SLUG, env('SECRETARIA_EMAIL'), env('STAFF_PASSWORD'))
    conserje = await RealSession.login(SLUG, env('CONSERJE_EMAIL'), env('STAFF_PASSWORD'))

    unit = (await admin.json('POST', 'family-units', 201, {})).public_id as string
    studentName = (
      await admin.json('POST', `family-units/${unit}/students`, 201, { student_person: student })
    ).display_name as string

    const user = await admin.json('POST', 'users', 201, {
      email: 'e2e-madre-autonoma-pantalla@example.com',
      person: { given_name: 'Marta', family_name_1: 'Ficticia', contact_phone: '600111222' },
      send_invitation: false,
      role_ids: [],
    })
    const guardian = (
      await admin.json('POST', 'guardians', 201, { user: user.public_id, family_unit: unit })
    ).public_id as string

    await admin.json('POST', 'guardian-links', 201, {
      guardian,
      student_person: student,
      relationship: 'madre',
      is_legal_guardian: true,
    })

    const text = (
      await admin.json('POST', 'terms-versions', 201, {
        kind: 'autorizacion_salida_autonoma',
        title_translations: { 'es-ES': 'Salida autónoma' },
        body_translations: { 'es-ES': 'Texto ficticio de prueba.' },
      })
    ).public_id as string

    await admin.json('POST', `terms-versions/${text}/publish`, 200)
    // Regla de edad de primaria: 10 años; el alumno 4 tiene 11 y está matriculado en primaria (seed `door academico`).
    await admin.json('PUT', 'autonomous-exit-age-rules', 200, {
      stage: 'primaria',
      min_age_years: 10,
    })
  })

  test.afterAll(async () => {
    await Promise.all(contexts.map((context) => context.close()))
    await Promise.all([admin, secretaria, conserje].map((s) => s?.dispose()))
  })

  test('CA-PRL-056: antes de la autorización el conserje ve «No puede salir solo» y ningún botón', async ({
    browser,
  }) => {
    const [context, page] = await openPage(browser, conserje)

    contexts.push(context)
    await page.goto(`/conserjeria/alumnos/${student}`)

    const indicator = page.locator('[data-slot="prl-autonomous-exit-indicator"]')

    await expect(indicator.getByText('No puede salir solo', { exact: true })).toBeVisible()
    await expect(indicator.locator('svg[aria-hidden="true"]')).toBeVisible()
    await expect(page.getByRole('button', { name: 'Registrar salida autónoma' })).toHaveCount(0)
  })

  test('CA-PRL-056: secretaría crea la autorización en la ficha de familia, sin recargar la página', async ({
    browser,
  }) => {
    const [context, page] = await openPage(browser, secretaria)

    contexts.push(context)
    await page.goto(`/familias/${unit}`)

    const card = page.getByRole('listitem').filter({
      has: page.getByRole('heading', { level: 3, name: studentName }),
    })

    await expect(card.getByText('Sin autorización', { exact: true })).toBeVisible()
    await card
      .getByRole('button', {
        name: `Registrar autorización de salida autónoma de ${studentName}`,
      })
      .click()

    const dialog = page.getByRole('dialog', {
      name: `Registrar autorización de salida autónoma de ${studentName}`,
    })

    await expect(dialog).toBeVisible()
    await dialog.getByRole('combobox', { name: 'Tutor que autoriza' }).click()
    await page.getByRole('option', { name: /^Marta/ }).click()
    await dialog.getByRole('combobox', { name: 'Texto legal publicado' }).click()
    await page.getByRole('option', { name: /Salida autónoma/ }).click()

    const created = page.waitForResponse(
      (r) => r.url().endsWith('/autonomous-exit-authorizations') && r.request().method() === 'POST',
    )

    await dialog.getByRole('button', { name: 'Registrar autorización' }).click()
    expect((await created).status()).toBe(201)
    await expect(dialog).toBeHidden()
    await expect(page.getByText('Autorización de salida autónoma registrada.')).toBeVisible()
    await expect(card.getByText('Autorización vigente', { exact: true })).toBeVisible()
  })

  test('CA-PRL-058: el conserje ve «Puede salir solo», registra la salida autónoma y la ve en el historial', async ({
    browser,
  }) => {
    const [context, page] = await openPage(browser, conserje)

    contexts.push(context)
    await page.goto(`/conserjeria/alumnos/${student}`)

    const indicator = page.locator('[data-slot="prl-autonomous-exit-indicator"]')

    await expect(indicator.getByText('Puede salir solo', { exact: true })).toBeVisible()
    await expect(indicator.locator('svg[aria-hidden="true"]')).toBeVisible()

    // Diálogo accesible: foco dentro, atrapado y Esc lo devuelve al botón.
    const open = page.getByRole('button', { name: 'Registrar salida autónoma' })

    await open.focus()
    await page.keyboard.press('Enter')

    const dialog = page.getByRole('dialog', { name: 'Registrar salida autónoma' })

    await expect(dialog).toBeVisible()

    for (let i = 0; i < 6; i++) {
      await page.keyboard.press('Tab')
      expect(await dialog.evaluate((el) => el.contains(document.activeElement))).toBe(true)
    }

    await page.keyboard.press('Escape')
    await expect(dialog).toBeHidden()
    await expect(open).toBeFocused()

    await open.click()

    const posted = page.waitForResponse(
      (r) => r.url().includes('/student-movements') && r.request().method() === 'POST',
    )

    await dialog.getByRole('button', { name: 'Registrar salida autónoma' }).click()

    const response = await posted

    expect(response.status()).toBe(201)

    const sent = response.request().postDataJSON() as Record<string, unknown>

    expect(sent).toMatchObject({ exit_mode: 'autonoma', direction: 'salida' })
    expect(sent).not.toHaveProperty('picked_up_by')
    expect(sent).not.toHaveProperty('verification_method')
    await expect(dialog).toBeHidden()
    await expect(
      page.getByRole('status').filter({ hasText: /^Salida autónoma registrada a las \d/ }),
    ).toBeVisible()

    // Historial en el servidor: una salida autónoma, sin persona que recoge, con su autorización.
    const history = await conserje.json('GET', `student-movements?student_person=${student}`, 200)

    expect(history.data).toHaveLength(1)
    expect(history.data[0]).toMatchObject({
      direction: 'salida',
      basis: 'autonoma',
      picked_up_by: null,
      verification_method: null,
    })
    expect(history.data[0].autonomous_exit_authorization).toBeTruthy()
  })

  test('CA-PRL-058: tras retirarla (secretaría, en pantalla), el indicador cambia y el botón desaparece', async ({
    browser,
  }) => {
    const [sContext, sPage] = await openPage(browser, secretaria)

    contexts.push(sContext)
    await sPage.goto(`/familias/${unit}`)

    const card = sPage.getByRole('listitem').filter({
      has: sPage.getByRole('heading', { level: 3, name: studentName }),
    })

    await card
      .getByRole('button', { name: `Retirar la autorización de salida autónoma de ${studentName}` })
      .click()

    const confirm = sPage.getByRole('alertdialog')

    await expect(confirm).toBeVisible()

    const withdrawn = sPage.waitForResponse(
      (r) => r.url().endsWith('/withdrawal') && r.request().method() === 'POST',
    )

    await confirm.getByRole('button', { name: 'Retirar autorización' }).click()
    expect((await withdrawn).status()).toBeLessThan(300)
    await expect(card.getByText('Autorización retirada', { exact: true })).toBeVisible()

    const [cContext, page] = await openPage(browser, conserje)

    contexts.push(cContext)
    await page.goto(`/conserjeria/alumnos/${student}`)

    const indicator = page.locator('[data-slot="prl-autonomous-exit-indicator"]')

    await expect(indicator.getByText('No puede salir solo', { exact: true })).toBeVisible()
    await expect(indicator.getByText('Puede salir solo', { exact: true })).toHaveCount(0)
    await expect(page.getByRole('button', { name: 'Registrar salida autónoma' })).toHaveCount(0)

    // El servidor lo confirma: ya no hay salida autónoma posible (422 sin motivo).
    const refused = await conserje.send('POST', 'student-movements', {
      student_person: student,
      direction: 'salida',
      exit_mode: 'autonoma',
    })

    expect(refused.status()).toBe(422)
  })
})
