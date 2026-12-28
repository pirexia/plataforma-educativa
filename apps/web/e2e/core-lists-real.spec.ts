import { test, expect, type Page } from '@playwright/test'
import { RealSession, skipUnlessLocalTarget } from './fixtures/realSession'
import { browserState, pageAs, closeAll } from './fixtures/alumReal'

/**
 * `docs/proceso/e2e-real-ci.md §9.4`, `CA-E2ECI-42` (`E2E-CI-d5`, fila C-01 de `e2e-real-ci-matriz.md`): los listados de usuarios
 * (`/administracion/usuarios`, `GET /users`) y de cursos académicos (`/administracion/cursos`, `GET /academic-years`), por la interfaz
 * del administrador contra la API real. Al ordenar y filtrar el estado queda en la URL (`sort`, `status`; **nunca `q` ni `cursor`**,
 * `RN-CORE-54`, `data-table/urlState.ts`) y las filas son las que devuelve la API real para los mismos parámetros (HTTP real con
 * cookie y CSRF). La tabla es headless: orden y filtro son del servidor, así que se compara con la API, no con valores fijos.
 *
 * **ESTADO COMPARTIDO** (suite `core`, un solo centro): el fichero ordena **antes** de `core-roles` y de `curso-academic-years`
 * (`core-l…` < `core-r…` < `cur…`). Para tener varias filas de cursos crea tres cursos **cerrados** y antiguos (2020-2021 a
 * 2022-2023: activar y cerrar uno a uno, sin dejar ninguno activo ni en planificación, que es como `curso-academic-years` espera el
 * centro; un curso en planificación no se puede borrar, `RN-CURSO-04`). Para tener usuarios en dos estados crea uno `pendiente`
 * (alta con invitación, mailer `log`) y lo da de baja al terminar.
 *
 * Accesos: 1 (administrador); el navegador reutiliza su cookie (`browserState`).
 *
 * Solo con `E2E_REAL_API=1`: `npm run test:e2e:real` (suite `core`, apps/web/scripts/e2e-real-api.sh).
 */
const SLUG = process.env.E2E_TENANT_SLUG ?? 'demo'
const ADMIN_EMAIL = process.env.E2E_ADMIN_EMAIL ?? ''
const ADMIN_PASSWORD = process.env.E2E_ADMIN_PASSWORD ?? ''

const YEARS: Array<[string, string, string]> = [
  ['2020-2021', '2020-09-01', '2021-06-30'],
  ['2021-2022', '2021-09-01', '2022-06-30'],
  ['2022-2023', '2022-09-01', '2023-06-30'],
]

test.describe('CA-E2ECI-42 (REQ-CORE, REQ-CURSO): listados de usuarios y de cursos con estado en la URL contra la API real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y un centro de pruebas: ejecútalo con `npm run test:e2e:real` (apps/web/scripts/e2e-real-api.sh).',
  )
  skipUnlessLocalTarget()

  test.use({ baseURL: process.env.E2E_BASE_URL ?? 'http://demo.plataforma.test:5173' })
  test.describe.configure({ mode: 'serial' })

  let admin: RealSession
  let adminState: Awaited<ReturnType<typeof browserState>>
  let pendingUserId = ''
  // Cursos creados por `beforeAll`: si falla entre activar y cerrar, `afterAll` cierra el que quede activo (un curso activo o en
  // planificación no se puede borrar, `RN-CURSO-04`, y rompería `curso-academic-years`).
  const yearIds: string[] = []
  const pendingEmail = `e2e-lista-${Date.now()}@example.com`

  test.beforeAll(async () => {
    admin = await RealSession.login(SLUG, ADMIN_EMAIL, ADMIN_PASSWORD)
    adminState = await browserState(admin)

    // Un usuario `pendiente` (alta con invitación) además de los `activo` del centro: el filtro por estado separa las filas.
    const user = await admin.json('POST', 'users', 201, {
      email: pendingEmail,
      person: { given_name: 'FicticioLista', family_name_1: 'Pendiente' },
      send_invitation: true,
    })

    pendingUserId = user.public_id as string

    for (const [code, startsOn, endsOn] of YEARS) {
      const year = (await admin.json('POST', 'academic-years', 201, {
        code,
        starts_on: startsOn,
        ends_on: endsOn,
      })) as { public_id: string }

      yearIds.push(year.public_id)
      await admin.json('POST', `academic-years/${year.public_id}/status`, 200, { status: 'activo' })
      await admin.json('POST', `academic-years/${year.public_id}/status`, 200, {
        status: 'cerrado',
      })
    }
  })

  test.afterAll(async () => {
    try {
      for (const id of yearIds) {
        const current = await admin?.send('GET', `academic-years/${id}`)

        if (current?.ok() && (await current.json()).status === 'activo') {
          await admin?.send('POST', `academic-years/${id}/status`, { status: 'cerrado' })
        }
      }

      if (pendingUserId !== '') {
        await admin.send('DELETE', `users/${pendingUserId}`)
      }
    } finally {
      await closeAll()
      await admin?.dispose()
    }
  })

  /** Filas de la pantalla: la primera columna de cada fila (la cabecera de fila `th`, o la primera celda). */
  const rowKeys = (page: Page, selector: string) => async (): Promise<string[]> =>
    (await page.locator(selector).allInnerTexts()).map((text) => text.trim())

  async function expectRowsToBe(read: () => Promise<string[]>, expected: string[]): Promise<void> {
    // Sin esto la comprobación sería vacua.
    expect(expected.length).toBeGreaterThan(0)
    await expect.poll(read, { timeout: 15_000 }).toEqual(expected)
  }

  /** RN-CORE-54: `q` y `cursor` nunca viajan a la URL. */
  const noQueryOrCursor = (page: Page): void => {
    expect(page.url()).not.toMatch(/[?&](q|cursor)=/)
  }

  test('CA-E2ECI-42 (C-01): usuarios: ordenar y filtrar dejan sort y status en la URL (sin q ni cursor) y las filas son las de GET /users', async ({
    browser,
  }) => {
    const page = await pageAs(browser, adminState)
    // Primera celda de datos de cada fila: «Correo de acceso» (la cabecera de fila es el nombre).
    const emails = rowKeys(page, 'tbody tr td:nth-of-type(1)')
    const apiEmails = async (query: string): Promise<string[]> =>
      (
        (await admin.json('GET', `users?per_page=25&page=1&${query}`, 200)).data as Array<{
          email: string
        }>
      ).map((user) => user.email)
    const emailHeader = page.getByRole('columnheader', { name: /^Correo de acceso/ })

    await page.goto('/administracion/usuarios')
    await expect(page.locator('tbody tr').first()).toBeVisible()

    // Orden ascendente y descendente por correo: aria-sort, URL y filas del servidor.
    await page
      .getByRole('button', { name: /^Correo de acceso, ordenar de forma ascendente$/ })
      .click()
    await expect(emailHeader).toHaveAttribute('aria-sort', 'ascending')
    await expect(page).toHaveURL(/[?&]sort=email(&|$)/)

    const asc = await apiEmails('sort=email')

    await expectRowsToBe(emails, asc)

    await page
      .getByRole('button', { name: /^Correo de acceso, ordenar de forma descendente$/ })
      .click()
    await expect(emailHeader).toHaveAttribute('aria-sort', 'descending')
    await expect(page).toHaveURL(/[?&]sort=-email(&|$)/)

    const desc = await apiEmails('sort=-email')

    expect(desc).not.toEqual(asc)
    await expectRowsToBe(emails, desc)

    // Filtro por estado: solo el usuario pendiente; el filtro y el orden conviven en la URL.
    await page.getByRole('button', { name: 'Estado', exact: true }).click()
    await page.getByRole('menuitemcheckbox', { name: 'Pendiente', exact: true }).click()
    await page.keyboard.press('Escape')
    await expect(page).toHaveURL(/[?&]status=pendiente(&|$)/)
    await expect(page).toHaveURL(/[?&]sort=-email(&|$)/)

    const pending = await apiEmails('status=pendiente&sort=-email')

    expect(pending).toContain(pendingEmail)
    expect(pending.length).toBeLessThan(desc.length)
    await expectRowsToBe(emails, pending)

    // La búsqueda `q` filtra pero no se escribe en la URL.
    await page.getByRole('searchbox', { name: 'Buscar' }).fill('FicticioLista')
    await expect.poll(async () => (await emails()).length).toBe(1)
    expect((await emails())[0]).toBe(pendingEmail)
    noQueryOrCursor(page)

    // #1112: cada grupo del menú «filas por página» tiene nombre accesible (su `aria-labelledby` apunta a un rótulo).
    await page.getByRole('button', { name: /por página/ }).click()
    await expect(page.getByRole('group', { name: 'Filas por página' })).toBeVisible()
    await page.keyboard.press('Escape')

    // Recargar conserva el orden y el filtro (están en la URL).
    await page.getByRole('searchbox', { name: 'Buscar' }).fill('')
    await page.reload()
    await expect(page).toHaveURL(/[?&]status=pendiente(&|$)/)
    await expect(emailHeader).toHaveAttribute('aria-sort', 'descending')
    await expectRowsToBe(emails, pending)
    noQueryOrCursor(page)
  })

  test('CA-E2ECI-42 (C-01): cursos: ordenar y filtrar dejan sort y status en la URL (sin q ni cursor) y las filas son las de GET /academic-years', async ({
    browser,
  }) => {
    const page = await pageAs(browser, adminState)
    const codes = rowKeys(page, 'tbody tr th')
    const apiCodes = async (query: string): Promise<string[]> =>
      (
        (await admin.json('GET', `academic-years?per_page=25&page=1&${query}`, 200)).data as Array<{
          code: string
        }>
      ).map((year) => year.code)
    const codeHeader = page.getByRole('columnheader', { name: /^Código/ })

    await page.goto('/administracion/cursos')
    await expect(page.locator('tbody tr').first()).toBeVisible()

    await page.getByRole('button', { name: /^Código, ordenar de forma ascendente$/ }).click()
    await expect(codeHeader).toHaveAttribute('aria-sort', 'ascending')
    await expect(page).toHaveURL(/[?&]sort=code(&|$)/)

    const asc = await apiCodes('sort=code')

    expect(asc).toEqual(expect.arrayContaining(YEARS.map(([code]) => code)))
    await expectRowsToBe(codes, asc)

    await page.getByRole('button', { name: /^Código, ordenar de forma descendente$/ }).click()
    await expect(codeHeader).toHaveAttribute('aria-sort', 'descending')
    await expect(page).toHaveURL(/[?&]sort=-code(&|$)/)

    const desc = await apiCodes('sort=-code')

    expect(desc).not.toEqual(asc)
    await expectRowsToBe(codes, desc)

    // Filtro por estado: «Cerrado» deja los tres cursos de prueba; «En planificación» no deja ninguno (estado vacío, igual que la API).
    await page.getByRole('button', { name: 'Estado', exact: true }).click()
    await page.getByRole('menuitemcheckbox', { name: 'Cerrado', exact: true }).click()
    await page.keyboard.press('Escape')
    await expect(page).toHaveURL(/[?&]status=cerrado(&|$)/)

    const closed = await apiCodes('status=cerrado&sort=-code')

    expect(closed).toEqual(expect.arrayContaining(YEARS.map(([code]) => code)))
    await expectRowsToBe(codes, closed)

    await page.getByRole('button', { name: /^Estado \(1\)$/ }).click()
    await page.getByRole('menuitemcheckbox', { name: 'Cerrado', exact: true }).click()
    await page.getByRole('menuitemcheckbox', { name: 'En planificación', exact: true }).click()
    await page.keyboard.press('Escape')
    await expect(page).toHaveURL(/[?&]status=planificacion(&|$)/)
    expect(await apiCodes('status=planificacion&sort=-code')).toEqual([])
    await expect(page.getByText('Ningún resultado con estos filtros.')).toBeVisible()
    await expect(page.locator('tbody tr')).toHaveCount(0)

    // Recargar conserva el filtro y el orden; `q` y `cursor` no aparecen.
    await page.reload()
    await expect(page).toHaveURL(/[?&]status=planificacion(&|$)/)
    await expect(page).toHaveURL(/[?&]sort=-code(&|$)/)
    noQueryOrCursor(page)
  })
})
