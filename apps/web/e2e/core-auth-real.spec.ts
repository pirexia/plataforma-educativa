/* eslint-disable @typescript-eslint/no-explicit-any -- cuerpos JSON de la API real, sin tipar a propósito (mismo criterio que fixtures/realSession.ts). */
import { test, expect, type Page } from '@playwright/test'
import { RealSession } from './fixtures/realSession'
import { totpCodeForStep, totpStep } from './fixtures/totp'

/**
 * `docs/proceso/e2e-real-ci.md §9.4`, bloque `-d3` (E2E-CI-d3, tramo 1; `OPEN-E2ECI-16/-17/-18`):
 *
 * - `CA-E2ECI-32` (A-01, `REQ-AUTH`): una credencial errónea en la pantalla de acceso `/entrar` muestra el mensaje genérico y no
 *   deja sesión (`GET /me` ⇒ `401`, por petición directa con la cookie del navegador; `RealSession.login` lanza en 4xx y no sirve).
 *   Usa a Marta Docente (`e2e-docente2`), usuaria sintética que ningún otro spec de `core` toca, con **un** solo fallo: el límite de
 *   accesos es de 5 por minuto y email y 5 fallos bloquean la cuenta 15 minutos.
 * - `CA-E2ECI-34` (A-08, `CA-AUTH-161`, `RN-AUTH-81`): el administrador, en `/administracion/mfa`, concede una exención a otro usuario
 *   (Daniel Docente, `e2e-docente`) y la revoca, con el listado y una lectura HTTP real; concederse una a sí mismo se rechaza (`403`).
 *   El buscador de la pantalla solo ofrece a quien una obligación de MFA alcanza (`EloquentMfaComplianceDirectory::listUsers`): Daniel
 *   no tiene rol, así que el spec le asigna por API un rol propio con `mfa_required` y, al terminar, se lo retira y lo borra (Daniel
 *   queda con los roles que tenía y sin exención viva). El administrador del centro tiene una exención viva propia (la del setup):
 *   no se toca.
 *
 * - `CA-E2ECI-33` (A-09..A-12, `REQ-AUTH-003`, `OPEN-E2ECI-17`, tramo 2): un usuario sintético con el rol `administrador_centro`
 *   (`mfa_required`), sin exención y con la obligación ya vencida (dato nuevo del modo `core` de `e2e-real-tenant.php`) inicia sesión y
 *   llega al muro `/cuenta/seguridad/obligatorio` (la API da `403 mfa-enrollment-required` fuera de la lista blanca); da de alta el
 *   TOTP (secreto de la pantalla + código calculado con `fixtures/totp.ts`), cierra sesión y vuelve a entrar con segundo factor
 *   (un código erróneo se rechaza); y el administrador le restablece el MFA desde `/administracion/mfa` (sesión cerrada y sin factor).
 *
 * Solo con `E2E_REAL_API=1`: `npm run test:e2e:real` (suite `core`, apps/web/scripts/e2e-real-api.sh).
 */
const BASE_URL = process.env.E2E_BASE_URL ?? 'http://demo.plataforma.test:5173'
const SLUG = process.env.E2E_TENANT_SLUG ?? 'demo'
const API_URL = process.env.VITE_API_URL ?? `http://${SLUG}.plataforma.test:8000/api/v1`
const ADMIN_EMAIL = process.env.E2E_ADMIN_EMAIL ?? ''
const ADMIN_PASSWORD = process.env.E2E_ADMIN_PASSWORD ?? ''
const DANIEL_EMAIL = 'e2e-docente@example.com'
const MARTA_EMAIL = 'e2e-docente2@example.com'
const MFA_EMAIL = process.env.E2E_MFA_EMAIL ?? ''
const MFA_PASSWORD = process.env.E2E_MFA_PASSWORD ?? ''

test.describe('CA-E2ECI-32 / CA-E2ECI-33 / CA-E2ECI-34 (REQ-AUTH): acceso y exenciones de MFA contra la API real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y un centro de pruebas: ejecútalo con `npm run test:e2e:real` (apps/web/scripts/e2e-real-api.sh).',
  )

  test.use({ baseURL: BASE_URL })

  // Presupuesto de accesos (10 por minuto y centro desde una IP): este fichero hace 7 inicios de sesión (CA-E2ECI-32/-33/-34) y el
  // siguiente de la suite `core` (`curso-academic-years`, que entra por pantalla y no reintenta un 429) arrancaría con el
  // contador casi lleno. Se deja pasar la ventana antes de salir del fichero (medido: sin espera, `curso-academic-years` recibía un 429 de 28 s).
  test.afterAll(async () => {
    test.setTimeout(60_000)
    await new Promise((resolve) => setTimeout(resolve, 35_000))
  })

  async function fillLogin(page: Page, email: string, password: string): Promise<void> {
    await page.goto('/entrar')
    await page.getByLabel(/correo/i).fill(email)
    await page.getByLabel(/contraseña/i).fill(password)
    await page.getByRole('button', { name: /entrar|acceder/i }).click()
  }

  test('CA-E2ECI-32: una credencial errónea en /entrar muestra el mensaje genérico y no deja sesión (GET /me 401)', async ({
    page,
  }) => {
    const attempt = page.waitForResponse(
      (r) => r.url().endsWith('/auth/session') && r.request().method() === 'POST',
    )

    await fillLogin(page, MARTA_EMAIL, `Mala-${Date.now()}-clave`)

    expect((await attempt).status()).toBe(401)
    await expect(page.getByRole('alert')).toContainText(
      'El correo electrónico o la contraseña no son correctos.',
    )
    await expect(page).toHaveURL(/\/entrar/)

    // Sin sesión: la misma cookie del navegador no autentica en la API real.
    const me = await page.request.get(`${API_URL}/me`, { headers: { Accept: 'application/json' } })

    expect(me.status()).toBe(401)
  })

  test('CA-E2ECI-33: usuario obligado a MFA: muro, alta de TOTP, reentrada con segundo factor y restablecimiento por el administrador', async ({
    page,
    browser,
  }) => {
    test.setTimeout(120_000)
    expect(MFA_EMAIL, 'usuario MFA del setup del modo core (E2E_MFA_EMAIL)').not.toBe('')

    // 1. Sin exención y con la gracia vencida: el acceso termina en el muro y la API lo confirma (403 fuera de la lista blanca).
    await fillLogin(page, MFA_EMAIL, MFA_PASSWORD)
    await expect(page).toHaveURL(/\/cuenta\/seguridad\/obligatorio/)
    await expect(page.getByRole('heading', { name: 'Activa tu segundo factor' })).toBeVisible()
    const blocked = await page.request.get(`${API_URL}/auth/sessions`, {
      headers: { Accept: 'application/json' },
    })

    expect(blocked.status()).toBe(403)
    expect((await blocked.json()).type).toBe('urn:pge:error:mfa-enrollment-required')

    // 2. Alta del TOTP por pantalla: el secreto base32 se lee de la pantalla y el código se calcula como una app de autenticación.
    await page.getByRole('button', { name: 'Activar aplicación de autenticación' }).click()
    const secret = (await page.getByText(/^[A-Z2-7]{32}$/).innerText()).trim()
    const enrollStep = totpStep(Date.now())

    await page
      .getByLabel('Código de 6 dígitos de tu aplicación')
      .fill(totpCodeForStep(secret, enrollStep))
    await page.getByRole('button', { name: 'Confirmar código' }).click()
    await page.getByTestId('recovery-codes-ack').check()
    await page.getByRole('button', { name: 'Continuar' }).click()
    await expect(page.getByRole('status')).toContainText(
      'Segundo factor activado. Ya puedes continuar.',
    )

    // El muro se levanta: el mismo endpoint que daba 403 responde ahora 200 y el factor consta como confirmado.
    const lifted = await page.request.get(`${API_URL}/auth/sessions`, {
      headers: { Accept: 'application/json' },
    })

    expect(lifted.status()).toBe(200)
    const mfa = await (
      await page.request.get(`${API_URL}/auth/mfa`, { headers: { Accept: 'application/json' } })
    ).json()

    expect(mfa.factors.map((f: Record<string, any>) => f.method)).toEqual(['totp'])

    // 3. Cierra sesión (menú de usuario) y vuelve a entrar: ahora pide el segundo factor.
    await page.getByRole('button', { name: 'Continuar' }).click()
    await expect(page).not.toHaveURL(/\/cuenta\/seguridad\/obligatorio/)
    await page.waitForLoadState('networkidle')
    // El menú se vuelve a pintar mientras la SPA recarga la sesión: se reintenta abrirlo y pulsar la opción.
    await expect(async () => {
      await page.getByRole('button', { name: /Menú de usuario/ }).click()
      await page.getByRole('menuitem', { name: 'Cerrar sesión' }).click({ timeout: 3_000 })
    }).toPass({ timeout: 20_000 })
    await expect(page).toHaveURL(/\/entrar/)

    await fillLogin(page, MFA_EMAIL, MFA_PASSWORD)
    await expect(page.getByRole('heading', { name: 'Verifica tu identidad' })).toBeVisible()
    const noSession = await page.request.get(`${API_URL}/me`, {
      headers: { Accept: 'application/json' },
    })

    expect(noSession.status()).toBe(401)

    // Un código erróneo se rechaza (si no, el segundo factor no protegería nada); el correcto, de un paso posterior al del alta
    // (un TOTP no se acepta dos veces, `last_used_step`), entra.
    const wrong = String(
      (Number(totpCodeForStep(secret, enrollStep + 1)) + 1) % 1_000_000,
    ).padStart(6, '0')

    await page.getByLabel('Código de 6 dígitos', { exact: true }).fill(wrong)
    await page.getByRole('button', { name: 'Verificar' }).click()
    await expect(page.getByRole('alert')).toContainText('El código no es correcto.')

    const loginStep = Math.max(totpStep(Date.now()), enrollStep + 1)

    await page
      .getByLabel('Código de 6 dígitos', { exact: true })
      .fill(totpCodeForStep(secret, loginStep))
    await page.getByRole('button', { name: 'Verificar' }).click()
    await expect(page).not.toHaveURL(/\/entrar/)
    expect(
      (
        await page.request.get(`${API_URL}/me`, { headers: { Accept: 'application/json' } })
      ).status(),
    ).toBe(200)

    // 4. El administrador le restablece el MFA desde /administracion/mfa.
    const adminContext = await browser.newContext({ baseURL: BASE_URL })

    try {
      const adminPage = await adminContext.newPage()

      await fillLogin(adminPage, ADMIN_EMAIL, ADMIN_PASSWORD)
      await expect(adminPage).not.toHaveURL(/\/entrar/)
      await adminPage.goto('/administracion/mfa')

      const area = adminPage.locator('#mfa-admin-reset-area')
      const stateOf = async (): Promise<string | undefined> => {
        const listing = await adminPage.request.get(
          `${API_URL}/mfa-compliance/users?per_page=100`,
          {
            headers: { Accept: 'application/json' },
          },
        )

        expect(listing.status()).toBe(200)

        return (await listing.json()).data.find(
          (row: Record<string, any>) => row.user.email === MFA_EMAIL,
        )?.state
      }

      expect(await stateOf()).toBe('enrolled')

      await area.getByLabel('Buscar usuario').fill(MFA_EMAIL)
      await area.getByRole('button', { name: new RegExp(MFA_EMAIL) }).click()
      await area.getByLabel(/Motivo/).fill('Restablecimiento de prueba E2E con datos sintéticos.')
      await area.getByRole('button', { name: 'Restablecer MFA', exact: true }).click()
      await expect(area.getByRole('status')).toContainText('MFA de Mónica Mfa restablecido.')
      expect(await stateOf()).toBe('pending')
    } finally {
      await adminContext.close()
    }

    // Sus sesiones se cierran y ya no tiene factor: el cumplimiento que ve el administrador pasa de «inscrito» a «pendiente» (obligación reabierta con plazo completo).
    const closed = await page.request.get(`${API_URL}/me`, {
      headers: { Accept: 'application/json' },
    })

    expect(closed.status()).toBe(401)
  })

  test('CA-E2ECI-34: el administrador concede y revoca una exención a otro usuario; concederse una a sí mismo da 403', async ({
    page,
  }) => {
    test.setTimeout(120_000)
    const admin = await RealSession.login(SLUG, ADMIN_EMAIL, ADMIN_PASSWORD)
    const listed = async (state: string): Promise<Array<Record<string, any>>> =>
      (await admin.json('GET', `mfa-exemptions?state=${state}&per_page=100`, 200)).data
    const daniel = (rows: Array<Record<string, any>>) =>
      rows.filter((row) => row.user.email === DANIEL_EMAIL)

    let roleId: string | null = null
    let danielId = ''
    let danielRoles: string[] = []

    try {
      const found = (await admin.json('GET', `users?q=${encodeURIComponent(DANIEL_EMAIL)}`, 200))
        .data
      const danielUser = found.find((u: Record<string, any>) => u.email === DANIEL_EMAIL)

      expect(danielUser, 'Daniel Docente sintético del setup').toBeTruthy()
      danielId = danielUser.public_id
      danielRoles = (await admin.json('GET', `users/${danielId}/roles`, 200)).data.map(
        (r: Record<string, any>) => r.public_id,
      )

      // El buscador de la pantalla solo ofrece a quien alcanza una obligación de MFA: rol propio con `mfa_required` para Daniel.
      const role = await admin.json('POST', 'roles', 201, {
        code: `e2e_mfa_${Date.now()}`,
        name: `E2E MFA ${Date.now()}`,
        mfa_required: true,
      })

      roleId = role.public_id
      await admin.json('PUT', `users/${danielId}/roles`, 200, {
        role_ids: [...danielRoles, roleId],
      })

      // Punto de partida: Daniel sin exención viva (si un intento anterior la dejó, se retira).
      for (const row of daniel(await listed('live'))) {
        await admin.json('DELETE', `mfa-exemptions/${row.public_id}`, 204)
      }
      const adminLiveBefore = (await listed('live')).filter((row) => row.user.email === ADMIN_EMAIL)

      expect(adminLiveBefore).toHaveLength(1)

      await fillLogin(page, ADMIN_EMAIL, ADMIN_PASSWORD)
      await expect(page).not.toHaveURL(/\/entrar/)
      await page.goto('/administracion/mfa')

      const area = page.getByRole('region', { name: 'Excepciones temporales' }).or(
        page.locator('section', {
          has: page.getByRole('heading', { name: 'Excepciones temporales' }),
        }),
      )
      const pick = async (email: string): Promise<void> => {
        await area.getByRole('button', { name: 'Conceder excepción' }).click()
        await area.getByLabel('Buscar usuario').fill(email)
        await area.getByRole('button', { name: new RegExp(email) }).click()
        await area.getByLabel(/Motivo/).fill('Exención de prueba E2E con datos sintéticos.')
        const expires = new Date(Date.now() + 30 * 86_400_000).toISOString().slice(0, 10)

        await area.getByLabel('Caduca el').fill(expires)
        await area.getByRole('button', { name: 'Conceder', exact: true }).click()
      }

      // Concesión por pantalla: aparece en el listado (estado «Viva») y en la lectura HTTP.
      await pick(DANIEL_EMAIL)
      const row = area.getByRole('row', { name: new RegExp(DANIEL_EMAIL) })

      await expect(row).toContainText('Viva')
      const granted = daniel(await listed('live'))

      expect(granted).toHaveLength(1)
      expect(granted[0].state).toBe('live')
      expect(granted[0].granted_by.given_name).not.toBe('')

      // Revocación por pantalla (diálogo de confirmación): sale de las vivas y consta como revocada.
      await row.getByRole('button', { name: /Revocar la excepción de Daniel/ }).click()
      await page
        .getByRole('alertdialog')
        .getByRole('button', { name: /Revocar la excepción de Daniel/ })
        .click()
      await expect(area.getByRole('row', { name: new RegExp(DANIEL_EMAIL) })).toHaveCount(0)
      expect(daniel(await listed('live'))).toHaveLength(0)
      const revoked = daniel(await listed('revoked'))

      expect(revoked.length).toBeGreaterThanOrEqual(1)
      expect(revoked.some((item) => item.public_id === granted[0].public_id)).toBe(true)

      // Autoexención: la pantalla muestra el rechazo del servidor y la API responde 403 sin crear nada.
      await pick(ADMIN_EMAIL)
      await expect(area.getByRole('alert')).toContainText(
        'No puedes concederte una excepción de MFA a ti mismo.',
      )
      const self = (await listed('live')).filter((item) => item.user.email === ADMIN_EMAIL)

      expect(self).toHaveLength(1)
      expect(self[0].public_id).toBe(adminLiveBefore[0].public_id)

      const adminPublicId = adminLiveBefore[0].user.public_id
      const direct = await admin.send('POST', 'mfa-exemptions', {
        user: adminPublicId,
        reason: 'Intento directo de autoexención, debe rechazarse.',
        expires_at: new Date(Date.now() + 30 * 86_400_000).toISOString(),
      })

      expect(direct.status()).toBe(403)
    } finally {
      // Daniel queda como estaba: sin exención viva y con sus roles de partida; el rol propio se borra.
      try {
        for (const row of daniel(await listed('live'))) {
          await admin.send('DELETE', `mfa-exemptions/${row.public_id}`)
        }
        if (danielId !== '') {
          await admin.send('PUT', `users/${danielId}/roles`, { role_ids: danielRoles })
        }
        if (roleId !== null) {
          await admin.send('DELETE', `roles/${roleId}`)
        }
      } finally {
        await admin.dispose()
      }
    }
  })
})
