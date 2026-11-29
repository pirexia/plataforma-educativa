/* eslint-disable @typescript-eslint/no-explicit-any -- cuerpos JSON de la API real, sin tipar a propósito (mismo criterio que fixtures/realSession.ts). */
import { test, expect, type Page } from '@playwright/test'
import { RealSession } from './fixtures/realSession'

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
 * Solo con `E2E_REAL_API=1`: `npm run test:e2e:real` (suite `core`, apps/web/scripts/e2e-real-api.sh).
 */
const BASE_URL = process.env.E2E_BASE_URL ?? 'http://demo.plataforma.test:5173'
const SLUG = process.env.E2E_TENANT_SLUG ?? 'demo'
const API_URL = process.env.VITE_API_URL ?? `http://${SLUG}.plataforma.test:8000/api/v1`
const ADMIN_EMAIL = process.env.E2E_ADMIN_EMAIL ?? ''
const ADMIN_PASSWORD = process.env.E2E_ADMIN_PASSWORD ?? ''
const DANIEL_EMAIL = 'e2e-docente@example.com'
const MARTA_EMAIL = 'e2e-docente2@example.com'

test.describe('CA-E2ECI-32 / CA-E2ECI-34 (REQ-AUTH): acceso y exenciones de MFA contra la API real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y un centro de pruebas: ejecútalo con `npm run test:e2e:real` (apps/web/scripts/e2e-real-api.sh).',
  )

  test.use({ baseURL: BASE_URL })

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
