/* eslint-disable @typescript-eslint/no-explicit-any -- cuerpos JSON de la API real, sin tipar a propósito (mismo criterio que fixtures/realSession.ts). */
import { test, expect, request as playwrightRequest, type Page } from '@playwright/test'
import { RealSession } from './fixtures/realSession'
import { totpCodeForStep, totpStep } from './fixtures/totp'
import { mailLogMark, waitForMailLink } from './fixtures/mailLog'
import { watchPage } from './fixtures/pageWatch'

/**
 * `docs/proceso/e2e-real-ci.md §9.4`, bloque `-d3` (E2E-CI-d3, tramo 1; `OPEN-E2ECI-16/-17/-18`):
 *
 * - `CA-E2ECI-32` (A-01, `REQ-AUTH`): una credencial errónea en la pantalla de acceso `/entrar` muestra el mensaje genérico y no
 *   deja sesión (`GET /me` ⇒ `401`, por petición directa con la cookie del navegador; `RealSession.login` lanza en 4xx y no sirve).
 *   Usa a Marta Docente (`e2e-docente2`), usuaria sintética que ningún otro spec de `core` toca, con **un** solo fallo: el límite de
 *   accesos es de 5 por minuto y email y 5 fallos bloquean la cuenta 15 minutos.
 * - `CA-E2ECI-34` (A-12, `CA-AUTH-161`, `RN-AUTH-81`): el administrador, en `/administracion/mfa`, concede una exención a otro usuario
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
 * - `CA-E2ECI-35` (A-02..A-04, `OPEN-E2ECI-16` = A, tramo 3): el correo del *mailer* `log` (`fixtures/mailLog.ts`) da el enlace de
 *   invitación (`/activar/{token}`), de recuperación (`/recuperar` → `/restablecer/{token}`) y de desbloqueo (`/desbloquear/{token}`);
 *   cada flujo, con un usuario propio y desechable, se completa por pantalla y la persona inicia sesión.
 * - `CA-E2ECI-63` (`REQ-AUTH-002`, #141): acceso con Google contra el proveedor simulado de desarrollo; el `302` del callback
 *   vuelve al origen de la SPA (`e2e-real-ci.md §9.8`).
 *
 * - `CA-E2ECI-36` (A-13, `OPEN-E2ECI-18` = A, tramo 3): Google y SSO institucional no son viables en E2E real (informe en
 *   `docs/proceso/e2e-real-ci.md §9.8`); `/administracion/sso` se cubre solo en listado y validación del formulario.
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

  // Presupuesto de accesos (10 por minuto y centro desde una IP): los siete primeros accesos de este fichero (CA-E2ECI-32/-33/-34) y
  // el de CA-E2ECI-36 quedan lejos de los que hace el último test (CA-E2ECI-35 desbloqueo), que espera 61 s desde su quinto fallo
  // antes de entrar; el siguiente fichero de la suite `core` (`curso-academic-years`, que no reintenta un 429) arranca con la
  // ventana casi vacía. Hasta el tramo 2 un `test.afterAll` de 35 s cubría ese hueco; con el tramo 3 ya no hace falta.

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
    const problem = await blocked.json()
    expect(problem.type).toBe('urn:pge:error:mfa-enrollment-required')
    // #488, INV-009: texto traducido, nunca la clave.
    expect(problem.title).not.toContain('errors.')
    expect(problem.detail).toBeTruthy()
    expect(problem.detail).not.toContain('errors.')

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
      // #116: sin rol elegido, el aviso aclara que el listado es de todo el centro.
      await expect(
        adminPage.getByText(
          'El listado muestra a todos los usuarios del centro, no solo a los de un rol.',
        ),
      ).toBeVisible()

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
      // Se espera al DELETE: con el diálogo modal el resto de la página queda `aria-hidden` y la fila
      // «desaparece» para `getByRole` antes de que la API confirme la revocación (#826).
      const revocation = page.waitForResponse(
        (response) =>
          response.request().method() === 'DELETE' && /\/mfa-exemptions\//.test(response.url()),
      )
      await page
        .getByRole('alertdialog')
        .getByRole('button', { name: /Revocar la excepción de Daniel/ })
        .click()
      expect((await revocation).status()).toBe(204)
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

  // --- Tramo 3: SSO (CA-E2ECI-36) y enlaces de correo (CA-E2ECI-35) ---------------------------------------------------------

  const STRONG_PASSWORD = (label: string): string => `Cl@ve-E2E-${label}-${Date.now()}-Segura9!`

  /** Cliente anónimo contra la API real (CSRF + cookie), para lo que la pantalla no hace o para repetir un canje. */
  async function anonymousApi() {
    const ctx = await playwrightRequest.newContext({
      extraHTTPHeaders: { Accept: 'application/json' },
    })
    const xsrf = async (): Promise<string> => {
      await ctx.get(`${API_URL}/auth/csrf-cookie`)
      const cookie = (await ctx.storageState()).cookies.find((c) => c.name === 'XSRF-TOKEN')

      return decodeURIComponent(cookie?.value ?? '')
    }

    return {
      post: async (path: string, data: unknown) =>
        ctx.fetch(`${API_URL}/${path}`, {
          method: 'POST',
          headers: { 'X-XSRF-TOKEN': await xsrf() },
          data: data as never,
        }),
      dispose: () => ctx.dispose(),
    }
  }

  /** Acceso por pantalla; ante un `429` (10 por minuto y centro desde una IP) espera lo que pide el servidor y repite. */
  async function signIn(page: Page, email: string, password: string): Promise<number> {
    for (let attempt = 0; ; attempt++) {
      const response = page.waitForResponse(
        (r) => r.url().endsWith('/auth/session') && r.request().method() === 'POST',
      )

      await fillLogin(page, email, password)
      const result = await response

      if (result.status() !== 429 || attempt >= 2) {
        return result.status()
      }

      const wait = Number(result.headers()['retry-after'] ?? '60')

      await new Promise((resolve) =>
        setTimeout(resolve, (Number.isFinite(wait) ? wait : 60) * 1000 + 500),
      )
    }
  }

  // Con la SPA (:5173) y la API (:8000) en orígenes distintos, como en desarrollo (ADR-030), el 302 del callback tiene que
  // volver a la SPA (#141). Proveedor simulado de `operacion.md §E.10` (`AUTH_OAUTH_DRIVER=fake`, compose.yaml).
  test('CA-E2ECI-63 (REQ-AUTH-002): acceso con Google (proveedor simulado): cancelado y correcto vuelven a la SPA', async ({
    page,
  }) => {
    const spaOrigin = new URL(BASE_URL).origin

    async function startGoogle(): Promise<void> {
      await page.goto('/entrar')
      await page.getByRole('button', { name: 'Google', exact: true }).click()
      await expect(page.getByRole('heading', { name: 'Proveedor de identidad simulado' })).toBeVisible()
    }

    await startGoogle()
    await page.getByRole('button', { name: /^Cancelar/ }).click()
    await expect(page).toHaveURL(`${spaOrigin}/entrar/google?resultado=cancelado`)
    await expect(page.getByText('Has cancelado el inicio de sesión con Google.')).toBeVisible()

    // Fusión por correo verificado (RN-AUTH-87) con la cuenta del administrador del centro: sesión creada y en la SPA.
    await startGoogle()
    await page.getByLabel('email', { exact: true }).fill(ADMIN_EMAIL)
    await page.getByRole('button', { name: 'Continuar' }).click()
    await expect(page).toHaveURL(`${spaOrigin}/`)
    const me = await page.request.get(`${API_URL}/me`, { headers: { Accept: 'application/json' } })
    expect(me.status()).toBe(200)
  })

  test('CA-E2ECI-36: /administracion/sso en listado y validación del formulario (Google real y SSO institucional no son viables en E2E real)', async ({
    page,
  }) => {
    test.setTimeout(120_000)
    await signIn(page, ADMIN_EMAIL, ADMIN_PASSWORD)
    await expect(page).not.toHaveURL(/\/entrar/)

    // Listado: el centro de pruebas no tiene ningún proveedor catalogado (pantalla y API real coinciden).
    await page.goto('/administracion/sso')
    await expect(
      page.getByRole('heading', { name: 'Proveedores de identidad', level: 1 }),
    ).toBeVisible()
    await expect(
      page.getByText('Este centro todavía no tiene ningún proveedor de identidad catalogado.'),
    ).toBeVisible()
    const providers = async (): Promise<Array<Record<string, any>>> => {
      const response = await page.request.get(`${API_URL}/identity-providers`, {
        headers: { Accept: 'application/json' },
      })

      expect(response.status()).toBe(200)

      return (await response.json()).data
    }

    expect(await providers()).toHaveLength(0)

    // Formulario: el servidor valida (INV-010) y la pantalla lo muestra; nada se crea y no se contacta con ningún proveedor.
    await page.getByRole('link', { name: 'Añadir proveedor' }).click()
    await expect(page).toHaveURL(/\/administracion\/sso\/nuevo/)
    await expect(page.getByRole('heading', { name: 'Nuevo proveedor de identidad' })).toBeVisible()

    await page.getByRole('button', { name: 'Guardar' }).click()
    await expect(page.getByRole('alert')).toContainText('es obligatorio')
    await expect(page).toHaveURL(/\/administracion\/sso\/nuevo/)

    await page.getByLabel('Nombre visible').fill('Proveedor ficticio E2E')
    await page.getByLabel('Identificador de cliente (client_id)').fill('cliente-ficticio-e2e')
    // Esquema no admitido (ni http ni https): la guarda lo rechaza antes de abrir ninguna conexión.
    await page
      .getByLabel('URL de descubrimiento')
      .fill('ftp://localhost/.well-known/openid-configuration')
    await page.getByRole('button', { name: 'Guardar' }).click()
    await expect(page.getByRole('alert')).toContainText('La URL de descubrimiento debe usar https.')

    // (La guarda de destinos no públicos, RN-AUTH-113, se relaja en la pila de desarrollo (`compose.yaml`: `AUTH_SSO_ALLOW_INSECURE_DISCOVERY`) para probar con un IdP de desarrollo: no es
    // observable aquí y se cubre con Pest; no se toca ningún proveedor externo.)
    await expect(page).toHaveURL(/\/administracion\/sso\/nuevo/)
    expect(await providers()).toHaveLength(0)
  })

  test.describe('CA-E2ECI-35: enlaces de correo (mailer log): invitación, recuperación y desbloqueo', () => {
    let admin: RealSession
    const createdUsers: string[] = []

    test.beforeAll(async () => {
      admin = await RealSession.login(SLUG, ADMIN_EMAIL, ADMIN_PASSWORD)
    })

    test.afterAll(async () => {
      try {
        for (const id of createdUsers) {
          await admin.send('DELETE', `users/${id}`)
        }
      } finally {
        await admin.dispose()
      }
    })

    /** Alta con invitación; devuelve la ruta `/activar/{token}` que llega al registro de correo. */
    async function invite(label: string): Promise<{ email: string; link: string }> {
      const email = `e2e-auth-${label}-${Date.now()}@example.com`
      const mark = await mailLogMark()
      const user = await admin.json('POST', 'users', 201, {
        email,
        person: { given_name: `Ficticio${label}`, family_name_1: 'Autenticacion' },
        send_invitation: true,
      })

      createdUsers.push(user.public_id as string)

      return { email, link: await waitForMailLink(mark, email, 'activar') }
    }

    async function activateByApi(link: string, password: string): Promise<void> {
      const api = await anonymousApi()

      try {
        const redeemed = await api.post('auth/invitation-redemptions', {
          token: link.split('/').pop(),
          password,
          password_confirmation: password,
        })

        expect(redeemed.status(), await redeemed.text()).toBeLessThan(300)
      } finally {
        await api.dispose()
      }
    }

    test('CA-E2ECI-35 invitación: el enlace del correo canjea la cuenta, solo una vez, y la persona inicia sesión', async ({
      page,
    }) => {
      // CA-AUTH-060 (#69): el flujo entero, sin error de consola ni llamada a un host externo.
      const seen = watchPage(page)

      test.setTimeout(120_000)
      const { email, link } = await invite('invitacion')
      const password = STRONG_PASSWORD('inv')

      await page.goto(link)
      await expect(page.getByRole('heading', { name: 'Activa tu cuenta' })).toBeVisible()
      await page.getByLabel('Contraseña nueva', { exact: true }).fill(password)
      await page.getByLabel('Confirma la contraseña nueva').fill(password)
      await page.getByRole('button', { name: 'Activar cuenta' }).click()
      await expect(page).toHaveURL(/\/entrar/)
      await expect(
        page.getByText('Tu cuenta se ha activado. Ya puedes iniciar sesión.'),
      ).toBeVisible()

      // El token es de un solo uso: repetir el canje da 410 (la pantalla lo muestra como enlace no válido).
      const api = await anonymousApi()

      try {
        const replay = await api.post('auth/invitation-redemptions', {
          token: link.split('/').pop(),
          password,
          password_confirmation: password,
        })

        expect(replay.status()).toBe(410)
      } finally {
        await api.dispose()
      }

      expect(await signIn(page, email, password)).toBe(200)
      await expect(page).not.toHaveURL(/\/entrar/)
      const me = await page.request.get(`${API_URL}/me`, {
        headers: { Accept: 'application/json' },
      })

      expect(me.status()).toBe(200)
      expect(seen.errors).toEqual([])
      expect(seen.external).toEqual([])

      // CA-AUTH-176 (REQ-AUTH-003, #1147): con un rol que solo lee MFA, la pantalla dice que falta el permiso para los roles.
      // Va aquí, tras comprobar la consola (el 403 deja su propio error), y sin gastar otro acceso del límite por minuto.
      const role = await admin.json('POST', 'roles', 201, {
        code: `e2e_solo_mfa_${Date.now()}`,
        name: `E2E solo MFA ${Date.now()}`,
      })

      try {
        // Con `mfa.leer` la ruta deja entrar, pero sin `rol.leer` el selector de roles recibe 403.
        await admin.json('PUT', `roles/${role.public_id}/permissions`, 200, {
          permissions: [{ code: 'mfa.leer', effect: 'allow', scope: 'todos' }],
        })
        await admin.json('PUT', `users/${createdUsers.at(-1)}/roles`, 200, {
          role_ids: [role.public_id],
        })

        await page.goto('/administracion/mfa')
        await expect(page.locator('h1 + p[role="alert"]')).toHaveText(
          'No tienes permiso para esta acción.',
        )
      } finally {
        await admin.send('PUT', `users/${createdUsers.at(-1)}/roles`, { role_ids: [] })
        await admin.send('DELETE', `roles/${role.public_id}`)
      }
    })

    test('CA-E2ECI-35 recuperación: /recuperar envía el enlace, /restablecer/{token} cambia la contraseña y se entra con la nueva', async ({
      page,
    }) => {
      // CA-AUTH-060 (#69): el flujo entero, sin error de consola ni llamada a un host externo.
      const seen = watchPage(page)

      test.setTimeout(120_000)
      const { email, link } = await invite('recuperacion')
      const oldPassword = STRONG_PASSWORD('old')
      const newPassword = STRONG_PASSWORD('new')

      await activateByApi(link, oldPassword)

      const mark = await mailLogMark()

      await page.goto('/recuperar')
      await page.getByLabel('Correo electrónico').fill(email)
      await page.getByRole('button', { name: 'Enviar enlace' }).click()
      await expect(page.getByRole('status')).toContainText(
        'Si existe una cuenta con ese correo, te hemos enviado un enlace para restablecer la contraseña.',
      )

      const resetLink = await waitForMailLink(mark, email, 'restablecer')

      await page.goto(resetLink)
      await expect(
        page.getByRole('heading', { name: 'Restablecer contraseña', level: 1 }),
      ).toBeVisible()
      await page.getByLabel('Contraseña nueva', { exact: true }).fill(newPassword)
      await page.getByLabel('Confirma la contraseña nueva').fill(newPassword)
      await page.getByRole('button', { name: 'Restablecer contraseña' }).click()
      await expect(page).toHaveURL(/\/entrar/)
      await expect(
        page.getByText('Tu contraseña se ha restablecido. Inicia sesión con la nueva contraseña.'),
      ).toBeVisible()

      // El token es de un solo uso.
      const api = await anonymousApi()

      try {
        const replay = await api.post('auth/password-resets', {
          token: resetLink.split('/').pop(),
          password: newPassword,
          password_confirmation: newPassword,
        })

        expect(replay.status()).toBe(410)
      } finally {
        await api.dispose()
      }

      expect(await signIn(page, email, newPassword)).toBe(200)
      await expect(page).not.toHaveURL(/\/entrar/)
      expect(seen.errors).toEqual([])
      expect(seen.external).toEqual([])
    })

    test('CA-E2ECI-35 desbloqueo: cinco fallos bloquean la cuenta, /desbloquear/{token} la libera y la persona entra', async ({
      page,
    }) => {
      // CA-AUTH-060 (#69): el flujo entero, sin error de consola ni llamada a un host externo.
      const seen = watchPage(page)

      test.setTimeout(240_000)
      const { email, link } = await invite('desbloqueo')
      const password = STRONG_PASSWORD('unl')

      await activateByApi(link, password)

      // Cinco fallos con la clave errónea (el quinto bloquea; el correo con el enlace sale del worker).
      const mark = await mailLogMark()
      const api = await anonymousApi()
      let lastFailure = 0

      try {
        for (let failures = 0; failures < 5;) {
          const response = await api.post('auth/session', {
            email,
            password: `Mala-${failures}-clave`,
          })

          if (response.status() === 429) {
            // Límite de accesos por IP (compartido con el resto del fichero): se espera lo que pide el servidor; no cuenta como fallo.
            const wait = Number(response.headers()['retry-after'] ?? '60')

            await new Promise((resolve) =>
              setTimeout(resolve, (Number.isFinite(wait) ? wait : 60) * 1000 + 500),
            )

            continue
          }

          expect(response.status()).toBe(401)
          failures++
          lastFailure = Date.now()
        }

        const lockouts = async (status: string): Promise<Array<Record<string, any>>> =>
          (
            await admin.json(
              'GET',
              `account-lockouts?q=${encodeURIComponent(email)}&status=${status}`,
              200,
            )
          ).data

        expect(await lockouts('vigente')).toHaveLength(1)
        expect(await lockouts('levantado')).toHaveLength(0)

        const unlockLink = await waitForMailLink(mark, email, 'desbloquear')

        // Única espera del test: los límites de acceso (5 por minuto y correo, 10 por IP) y 60 s desde el último fallo; después, con la
        // clave CORRECTA, la cuenta sigue bloqueada (423) hasta que se usa el enlace del correo.
        const remaining = lastFailure + 61_000 - Date.now()

        if (remaining > 0) {
          await new Promise((resolve) => setTimeout(resolve, remaining))
        }

        const blocked = await api.post('auth/session', { email, password })

        expect(blocked.status()).toBe(423)

        await page.goto(unlockLink)
        await expect(page.getByRole('heading', { name: 'Desbloquear cuenta' })).toBeVisible()
        await page.getByRole('button', { name: 'Desbloquear cuenta ahora' }).click()
        await expect(page.getByRole('status')).toContainText(
          'Tu cuenta ha sido desbloqueada. Ya puedes iniciar sesión.',
        )

        expect(await lockouts('vigente')).toHaveLength(0)
        expect(await lockouts('levantado')).toHaveLength(1)
      } finally {
        await api.dispose()
      }

      expect(await signIn(page, email, password)).toBe(200)
      await expect(page).not.toHaveURL(/\/entrar/)
      expect(seen.errors).toEqual([])
      expect(seen.external).toEqual([])
    })
  })
})
