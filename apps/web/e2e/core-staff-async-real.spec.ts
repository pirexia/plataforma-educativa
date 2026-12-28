/* eslint-disable @typescript-eslint/no-explicit-any -- cuerpos JSON de la API real, sin tipar a propósito (mismo criterio que fixtures/realSession.ts). */
import { test, expect, request as playwrightRequest } from '@playwright/test'
import { RealSession } from './fixtures/realSession'
import { browserState, pageAs, closeAll } from './fixtures/alumReal'
import { downloadExportCsv } from './fixtures/dataExport'
import { pngWidth, syntheticPng } from './fixtures/syntheticPng'

/**
 * `docs/proceso/e2e-real-ci.md §9.4`, bloque `-d4` (E2E-CI-d4, tramo 2; matriz `§4.2`): escrituras con cola (worker real) y con
 * ficheros en Garage, cada una completada por la interfaz y confirmada con una lectura HTTP real.
 *
 * - C-07 (`CA-E2ECI-37`, `REQ-CORE`): importación de usuarios por fichero `/administracion/importaciones`: el job `ValidateUserImport`
 *   (cola `core-imports`) señala la fila inválida, se ejecuta el lote y solo se crean las filas válidas.
 * - C-09 (`CA-E2ECI-38`, `REQ-CORE-005`): auditoría `/administracion/auditoria`: tras una escritura del propio spec, el administrador
 *   filtra, la encuentra y exporta (cola `core-exports`); el CSV se descarga de Garage y contiene esa fila.
 * - C-11 (`CA-E2ECI-37`, `REQ-CORE`): activos de marca `/administracion/centro/marca`: rechazos del servidor por tipo, sustitución y
 *   eliminación del logotipo con el objeto servido desde Garage. Estado compartido: el logotipo vuelve siempre a como estaba.
 *
 * Presupuesto de accesos (10 por minuto y centro desde una IP): UN acceso en todo el fichero (administrador). El fichero se nombra para
 * correr entre `core-scroll-real` y `core-staff-writes-real` (Playwright ordena por nombre) y no acercarse al `429` de
 * `curso-academic-years`, que no reintenta.
 *
 * Solo con `E2E_REAL_API=1`: `npm run test:e2e:real` (suite `core`, apps/web/scripts/e2e-real-api.sh).
 */
const BASE_URL = process.env.E2E_BASE_URL ?? 'http://demo.plataforma.test:5173'
const SLUG = process.env.E2E_TENANT_SLUG ?? 'demo'
const ADMIN_EMAIL = process.env.E2E_ADMIN_EMAIL ?? ''
const ADMIN_PASSWORD = process.env.E2E_ADMIN_PASSWORD ?? ''

const IMPORT_HEADER =
  'email;given_name;family_name_1;family_name_2;document_type;document_number;birth_date;contact_email;contact_phone;locale;roles'

test.describe('CA-E2ECI-37 / CA-E2ECI-38 (REQ-CORE): importación, auditoría y marca contra la API real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y un centro de pruebas: ejecútalo con `npm run test:e2e:real` (apps/web/scripts/e2e-real-api.sh).',
  )

  test.use({ baseURL: BASE_URL })

  let admin: RealSession
  let adminState: Awaited<ReturnType<typeof browserState>>
  const tag = String(Date.now())
  const userIds: string[] = []

  test.beforeAll(async () => {
    admin = await RealSession.login(SLUG, ADMIN_EMAIL, ADMIN_PASSWORD)
    adminState = await browserState(admin)
  })

  test.afterAll(async () => {
    try {
      for (const id of userIds) {
        await admin.send('DELETE', `users/${id}`)
      }
    } finally {
      await closeAll()
      await admin.dispose()
    }
  })

  test('CA-E2ECI-37 (C-07): importación por fichero: la fila inválida se señala, se ejecuta y solo se crean las válidas (GET /user-imports, GET /users)', async ({
    browser,
  }) => {
    test.setTimeout(120_000)

    const okOne = `e2e-imp-uno-${tag}@example.com`
    const okTwo = `e2e-imp-dos-${tag}@example.com`
    const bad = `e2e-imp-malo-${tag}-sin-arroba`
    const row = (email: string, name: string): string =>
      [email, name, 'ImportadoE2E', '', '', '', '', '', '', '', ''].join(';')
    const csv = [
      IMPORT_HEADER,
      row(okOne, 'FicticioUno'),
      row(okTwo, 'FicticioDos'),
      row(bad, 'FicticioMalo'),
    ].join('\n')

    try {
      const page = await pageAs(browser, adminState)

      await page.goto('/administracion/importaciones')
      await expect(
        page.getByRole('heading', { level: 1, name: 'Importación de usuarios' }),
      ).toBeVisible()

      await page.locator('#user-import-file').setInputFiles({
        name: `usuarios-e2e-${tag}.csv`,
        mimeType: 'text/csv',
        buffer: Buffer.from(csv),
      })
      await page.getByLabel('Enviar invitaciones a los usuarios importados').uncheck()
      await page.getByRole('button', { name: 'Subir y validar' }).click()

      // El worker real valida el lote (cola `core-imports`): estado «Validado», una fila con error y su motivo en pantalla.
      await expect(page).toHaveURL(/\/administracion\/importaciones\/[0-9A-Za-z]+$/)

      const importId = page.url().split('/').pop() as string

      await expect(page.getByTestId('user-import-status')).toContainText('Validado', {
        timeout: 60_000,
      })
      await expect(
        page.getByText('El valor de la columna «email» no tiene un formato válido.'),
      ).toBeVisible()

      const validated = await admin.json('GET', `user-imports/${importId}`, 200)

      // INV-003 (#1100): entregar `report_url` queda auditado como lectura.
      expect(validated.report_url).toBeTruthy()
      const reads = await admin.json(
        'GET',
        'audit-logs?event=read&auditable_type=user_import&limit=100',
        200,
      )
      expect((reads.data as any[]).map((log) => log.auditable_public_id)).toContain(importId)

      expect(validated.status).toBe('validado')
      expect(validated.row_count).toBe(3)
      expect(validated.error_count).toBe(1)
      // La validación no escribe filas de negocio.
      expect(
        (
          await admin.json('GET', `users?q=${encodeURIComponent(`e2e-imp-`)}&per_page=100`, 200)
        ).data.filter((u: any) => String(u.email).includes(tag)),
      ).toHaveLength(0)

      // Ejecuta el lote: se crean las dos filas válidas y se omite la inválida.
      await page.getByRole('button', { name: 'Ejecutar', exact: true }).click()
      await page
        .getByRole('alertdialog')
        .getByRole('button', { name: `Ejecutar la importación de usuarios-e2e-${tag}.csv` })
        .click()
      await expect(page.getByTestId('user-import-status')).toContainText('Completado', {
        timeout: 60_000,
      })

      const done = await admin.json('GET', `user-imports/${importId}`, 200)

      expect(done.status).toBe('completado')
      expect(done.created_count).toBe(2)
      expect(done.error_count).toBe(1)

      const found = (await admin.json('GET', `users?q=${tag}&per_page=100`, 200)).data as any[]

      for (const user of found) {
        userIds.push(user.public_id as string)
      }

      expect(found.map((u) => u.email).sort()).toEqual([okOne, okTwo].sort())
      expect(found.some((u) => String(u.email).includes('sin-arroba'))).toBe(false)
    } finally {
      // Ya creados (aunque el test fallara tras ejecutar): se localizan por la etiqueta y se borran en `afterAll`.
      const leftovers = (await admin.json('GET', `users?q=${tag}&per_page=100`, 200)).data as any[]

      for (const user of leftovers) {
        if (!userIds.includes(user.public_id as string)) {
          userIds.push(user.public_id as string)
        }
      }
    }
  })

  test('CA-E2ECI-38 (C-09, #319): la escritura del propio spec se filtra en la auditoría, se encuentra y su exportación se descarga de Garage', async ({
    browser,
  }) => {
    test.setTimeout(120_000)

    // Escritura propia del spec: alta de un usuario por el administrador (evento `created`, entidad `user`).
    const created = await admin.json('POST', 'users', 201, {
      email: `e2e-audit-${tag}@example.com`,
      person: { given_name: 'FicticioAuditoria', family_name_1: 'Escrituras' },
      send_invitation: false,
    })
    const publicId = created.public_id as string

    userIds.push(publicId)

    const page = await pageAs(browser, adminState)

    await page.goto('/administracion/auditoria')
    await expect(
      page.getByRole('heading', { level: 1, name: 'Registro de auditoría' }),
    ).toBeVisible()

    // Filtra por operación «Creación» y entidad «Usuario».
    await page.getByRole('button', { name: /^Operación/ }).click()
    await page.getByRole('menuitemcheckbox', { name: 'Alta', exact: true }).click()
    await page.keyboard.press('Escape')
    await page.getByRole('button', { name: /^Entidad/ }).click()
    await page.getByRole('menuitemcheckbox', { name: 'Usuario', exact: true }).click()
    await page.keyboard.press('Escape')

    // Muestra la columna «Identificador» (oculta por defecto) y encuentra la fila propia.
    await page.getByRole('button', { name: 'Columnas', exact: true }).click()
    await page.getByRole('menuitemcheckbox', { name: 'Identificador' }).click()
    await page.keyboard.press('Escape')
    await expect(page.getByRole('cell', { name: publicId })).toBeVisible({ timeout: 30_000 })

    // Exporta con esos filtros: 202, cola `core-exports` y descarga desde Garage.
    const [exportResponse] = await Promise.all([
      page.waitForResponse(
        (response) =>
          response.url().includes('/audit-logs/exports') && response.request().method() === 'POST',
      ),
      page.getByRole('button', { name: 'Exportar' }).click(),
    ])

    expect(exportResponse.status(), await exportResponse.text()).toBe(202)
    expect(exportResponse.request().postDataJSON()).toMatchObject({
      format: 'csv',
      event: ['created'],
      auditable_type: ['user'],
    })
    await expect(page.getByText('Preparando exportación…')).toBeVisible()

    const csv = await downloadExportCsv(
      { send: (method, path) => admin.send(method, path) },
      ((await exportResponse.json()) as { public_id: string }).public_id,
    )
    const lines = csv.trim().split(/\r?\n/)

    expect(lines[0]).toBe(
      'occurred_at,actor,actor_type,auditable_type,auditable_public_id,event,request_id',
    )

    const rows = lines.slice(1).map((line) => line.split(','))
    const mine = rows.filter((cells) => cells[4] === publicId)

    expect(mine).toHaveLength(1)
    expect(mine[0][3]).toBe('user')
    expect(mine[0][5]).toBe('created')
    // El CSV respeta el filtro: todas las filas son altas de usuario.
    expect(rows.every((cells) => cells[3] === 'user' && cells[5] === 'created')).toBe(true)

    // #319: el `POST` admite, como el `GET`, varios valores separados por comas en un escalar. El módulo del alta propia va
    // el segundo, para que ni la cadena entera ni solo su primer valor la encuentren.
    const commas = await admin.json('POST', 'audit-logs/exports', 202, {
      format: 'csv',
      module: 'auth,core',
      actor_type: 'system,user',
      event: ['created'],
      auditable_type: ['user'],
    })
    const filtered = await downloadExportCsv(
      { send: (method, path) => admin.send(method, path) },
      commas.public_id as string,
    )

    expect(filtered).toContain(publicId)
  })

  test('CA-E2ECI-37 (C-11): logotipo del centro: el servidor rechaza tipos que no encajan y, aceptado, se sustituye y se elimina (GET /tenant/branding, Garage); queda sin logotipo', async ({
    browser,
  }) => {
    const branding = async (): Promise<Record<string, any>> =>
      admin.json('GET', 'tenant/branding', 200)
    const store = await playwrightRequest.newContext()
    const initial = await branding()

    // El centro `core` parte sin logotipo (se restaura a eso al terminar); otro estado no se podría reponer.
    expect(
      initial.logo_url,
      'el centro de pruebas ya tiene logotipo: no se puede restaurar',
    ).toBeNull()

    try {
      const page = await pageAs(browser, adminState)
      const section = page.getByRole('region', { name: 'Logotipo' })
      const input = page.getByTestId('branding-file-logo')

      await page.goto('/administracion/centro/marca')
      await expect(page.getByRole('heading', { level: 1, name: 'Activos de marca' })).toBeVisible()
      await expect(section.getByText('No hay logotipo.')).toBeVisible()

      // 422: un PNG real con extensión `.webp` (el cliente lo admite por su tipo declarado; el servidor mira el contenido).
      await input.setInputFiles({
        name: 'logo-falso.webp',
        mimeType: 'image/webp',
        buffer: syntheticPng(32, 32),
      })
      await expect(section.getByRole('alert')).toContainText(
        'El tipo real del archivo no coincide con el declarado.',
      )
      expect((await branding()).logo_url).toBeNull()

      // 415: texto con nombre y tipo declarado de PNG.
      await input.setInputFiles({
        name: 'logo-texto.png',
        mimeType: 'image/png',
        buffer: Buffer.from('esto no es una imagen'),
      })
      await expect(section.getByRole('alert').filter({ hasText: /\S/ })).toHaveCount(1)
      await expect(section.getByRole('status')).toHaveCount(0)
      expect((await branding()).logo_url).toBeNull()

      // SVG (#54, RSEC-OWASP-012): con declaraciones de DTD se rechaza antes de parsear y no se guarda nada.
      const rejected = await admin.upload('PUT', 'tenant/settings/assets/logo', 422, {
        file: {
          name: 'logo.svg',
          mimeType: 'image/svg+xml',
          buffer: Buffer.from(
            '<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY a "aaaaaaaaaa">]><svg xmlns="http://www.w3.org/2000/svg"><text>&a;</text></svg>',
          ),
        },
      })
      expect(JSON.stringify(rejected)).toContain('core.validation.svg_unrepairable')
      expect((await branding()).logo_url).toBeNull()

      // Subida correcta: el objeto se sirve desde Garage por la URL firmada.
      await input.setInputFiles({
        name: 'logo.png',
        mimeType: 'image/png',
        // Con un comentario `tEXt`: el objeto guardado no puede llevar metadatos (#491).
        buffer: syntheticPng(32, 32, 'METADATO-QUE-DEBE-DESAPARECER'),
      })
      await expect(section.getByRole('status')).toContainText('Imagen guardada.')
      await expect(section.getByRole('alert')).toHaveCount(0)

      const first = (await branding()).logo_url as string
      const firstFile = await store.get(first)

      expect(first).toBeTruthy()
      expect(
        firstFile.status(),
        'la URL firmada del logotipo debe servir el objeto desde Garage',
      ).toBe(200)
      expect(firstFile.headers()['content-type']).toContain('image/png')
      const firstBody = await firstFile.body()
      expect(pngWidth(firstBody)).toBe(32)
      expect(firstBody.includes('METADATO-QUE-DEBE-DESAPARECER')).toBe(false)

      // Sustitución: otra imagen, otro objeto.
      await input.setInputFiles({
        name: 'logo.png',
        mimeType: 'image/png',
        buffer: syntheticPng(48, 48),
      })
      await expect(section.getByRole('status')).toContainText('Imagen guardada.')

      const second = (await branding()).logo_url as string
      const secondFile = await store.get(second)

      expect(second).not.toBe(first)
      expect(secondFile.status()).toBe(200)
      expect(pngWidth(await secondFile.body())).toBe(48)

      // Eliminación con confirmación: el centro vuelve a no tener logotipo.
      await section.getByRole('button', { name: 'Eliminar logotipo' }).click()
      await page
        .getByRole('alertdialog')
        .getByRole('button', { name: /^Eliminar el logotipo de / })
        .click()
      await expect(section.getByRole('status')).toContainText('Imagen eliminada.')
      await expect(section.getByText('No hay logotipo.')).toBeVisible()
      expect((await branding()).logo_url).toBeNull()
    } finally {
      // Estado compartido con los specs siguientes: sin logotipo, como al empezar (404 si ya no hay).
      const cleanup = await admin.send('DELETE', 'tenant/settings/assets/logo')

      expect([204, 404]).toContain(cleanup.status())
      await store.dispose()
    }

    expect((await branding()).logo_url).toBe(initial.logo_url)
  })
})
