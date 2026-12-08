import { copyFileSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { expect, test, type Page } from '@playwright/test'
import { skipUnlessLocalTarget } from './fixtures/realSession'

/**
 * `docs/proceso/e2e-real-ci.md §9.13` (E2E-CI-e, tramo 1), `CA-E2ECI-51` y `CA-E2ECI-55`: capturas visuales de la lista cerrada
 * de `RN-UI-07` (7 pantallas x claro/oscuro = 14 PNG) contra la API real, sin comparación automática.
 *
 * Un único test y un único acceso por `/entrar` (presupuesto de accesos de la suite `acad-timetable`). No escribe nada en el centro.
 * Corre DESPUÉS de `acad-timetable.spec.ts` (nombre `acad-v…` > `acad-t…`, `--workers=1`) y lee los datos que ese spec deja.
 * Los nombres de fichero salen de `e2e-real-capturas-manifiesto.json`. Directorio: `E2E_CAPTURAS_DIR` o `apps/web/e2e-capturas/`.
 */

type Tema = 'claro' | 'oscuro'
type Captura = { pantalla: string; ruta: string; tema: Tema; fichero: string }
type Manifiesto = { viewport: { ancho: number; alto: number }; capturas: Captura[] }

const AQUI = dirname(fileURLToPath(import.meta.url))
const RUTA_MANIFIESTO = resolve(AQUI, 'e2e-real-capturas-manifiesto.json')
const MANIFIESTO = JSON.parse(readFileSync(RUTA_MANIFIESTO, 'utf8')) as Manifiesto
const DIRECTORIO = process.env.E2E_CAPTURAS_DIR ?? resolve(AQUI, '../e2e-capturas')
const CENTRO_SINTETICO = 'Centro ficticio e2e (CA-PERM-133)'
const TEMAS: Tema[] = ['claro', 'oscuro']

function fichero(pantalla: string, tema: Tema): string {
  const c = MANIFIESTO.capturas.find((x) => x.pantalla === pantalla && x.tema === tema)
  if (!c) throw new Error(`El manifiesto no tiene la captura ${pantalla} (${tema}).`)

  return c.fichero
}

async function aplicarTema(page: Page, tema: Tema): Promise<void> {
  // Mecanismo de la SPA (`useColorScheme`): preferencia en `localStorage`; se lee al arrancar, así que sigue una navegación completa.
  await page.evaluate(
    (v) => window.localStorage.setItem('plataforma.color-mode', v),
    tema === 'oscuro' ? 'dark' : 'light',
  )
}

async function comprobarTema(page: Page, tema: Tema): Promise<void> {
  const html = page.locator('html')
  if (tema === 'oscuro') await expect(html).toHaveClass(/(^|\s)dark(\s|$)/)
  else await expect(html).not.toHaveClass(/(^|\s)dark(\s|$)/)
}

async function capturar(page: Page, pantalla: string, tema: Tema): Promise<void> {
  await comprobarTema(page, tema)
  mkdirSync(DIRECTORIO, { recursive: true })
  // El manifiesto viaja con las capturas en el artefacto (`§9.13.3`).
  copyFileSync(RUTA_MANIFIESTO, resolve(DIRECTORIO, 'e2e-real-capturas-manifiesto.json'))
  const bytes = await page.screenshot({ animations: 'disabled', caret: 'hide', fullPage: false })
  writeFileSync(resolve(DIRECTORIO, fichero(pantalla, tema)), bytes)
}

/** `RN-CORE-64`, WCAG 2.2 1.4.10 (#846): nada del diálogo sobresale de su cuadro, ni el cuadro de la ventana. */
async function comprobarSinDesborde(page: Page, ancho: number): Promise<void> {
  await expect
    .poll(
      () =>
        page.getByRole('alertdialog').evaluate((el) => {
          const caja = el.getBoundingClientRect()
          const fuera = [...el.querySelectorAll('*')]
            .filter((hijo) => {
              const b = hijo.getBoundingClientRect()

              return b.width > 1 && (b.left < caja.left - 0.5 || b.right > caja.right + 0.5)
            })
            .map((hijo) => hijo.getAttribute('data-slot') ?? hijo.tagName)
          if (caja.left < 0 || caja.right > window.innerWidth)
            fuera.push('cuadro fuera de la ventana')

          return fuera
        }),
      { message: `El diálogo de confirmación desborda a ${ancho} px de ancho` },
    )
    .toEqual([])
}

/**
 * Caso determinista de #846: el nombre del usuario sintético varía entre ejecuciones, así que se alargan a mano los textos del
 * diálogo ya pintado (frase larga y palabra sin espacios) y se vuelve a medir. Solo toca el DOM; después se cancela.
 */
async function alargarTextos(page: Page): Promise<void> {
  await page.getByRole('alertdialog').evaluate((el) => {
    const frase = 'Dar de baja a María de los Ángeles Fernández de Córdoba y Gutiérrez de la Torre'
    const palabra = 'direccion.administrativa.del.centro.ficticio.de.pruebas@example.com'
    const textos: [string, string][] = [
      ['[data-slot="alert-dialog-title"]', frase],
      ['[data-slot="alert-dialog-description"]', palabra],
      ['[data-slot="alert-dialog-footer"] button:last-of-type', `${frase} ${palabra}`],
    ]
    for (const [selector, texto] of textos) {
      const nodo = el.querySelector(selector)
      if (!nodo) throw new Error(`El diálogo no tiene ${selector}`)
      nodo.textContent = texto
    }
  })
}

test.describe('CA-E2ECI-51 / CA-E2ECI-55 (E2E-CI-e): capturas visuales contra la API real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y un centro de pruebas: ejecútalo con `npm run test:e2e:real` (apps/web/scripts/e2e-real-api.sh).',
  )
  skipUnlessLocalTarget()

  test.use({
    baseURL: process.env.E2E_BASE_URL ?? 'http://demo.plataforma.test:5173',
    viewport: { width: MANIFIESTO.viewport.ancho, height: MANIFIESTO.viewport.alto },
    timezoneId: 'Europe/Madrid',
    colorScheme: 'light',
  })

  test('CA-E2ECI-51: las 14 capturas de RN-UI-07 (7 pantallas x claro y oscuro)', async ({
    page,
  }) => {
    // 14 capturas, dos accesos y las mediciones del diálogo: en el CI no cabe en los 30 s por defecto (#849).
    test.setTimeout(90_000)
    const escrituras: string[] = []
    page.on('request', (r) => {
      if (!['GET', 'HEAD', 'OPTIONS'].includes(r.method()) && r.url().includes('/api/v1/')) {
        escrituras.push(`${r.method()} ${new URL(r.url()).pathname}`)
      }
    })

    // 1. Acceso, sin sesión, antes de enviar el formulario (en los dos temas).
    for (const tema of TEMAS) {
      const csrf = page.waitForResponse((r) => r.url().includes('/auth/csrf-cookie'))
      await page.goto('/entrar')
      await aplicarTema(page, tema)
      await page.reload()
      await csrf
      await expect(page).toHaveURL(/\/entrar$/)
      await expect(page.getByRole('heading', { level: 1, name: 'Iniciar sesión' })).toBeVisible()
      await capturar(page, 'acceso', tema)
    }

    // Único acceso (CA-E2ECI-55): espera `csrf-cookie`; un 429 hace fallar el test sin reintentar.
    const csrf = page.waitForResponse((r) => r.url().includes('/auth/csrf-cookie'))
    await page.goto('/entrar')
    await csrf
    await page.getByLabel(/correo/i).fill(process.env.E2E_ADMIN_EMAIL ?? '')
    await page.getByLabel(/contraseña/i).fill(process.env.E2E_ADMIN_PASSWORD ?? '')
    const sesion = page.waitForResponse(
      (r) => r.url().includes('/auth/session') && r.request().method() === 'POST',
    )
    await page.getByRole('button', { name: /entrar|acceder/i }).click()
    expect((await sesion).status()).toBe(200)
    await expect(page).not.toHaveURL(/\/entrar/)

    // Centro sintético (deuda B5, CA-E2ECI-58) y datos de `acad-timetable.spec.ts`, solo lectura.
    await page.goto('/')
    await expect(page.getByRole('paragraph').filter({ hasText: CENTRO_SINTETICO })).toBeVisible()
    const api = process.env.VITE_API_URL ?? ''
    expect(api, 'VITE_API_URL lo exporta e2e-vite-api-url.sh').not.toBe('')
    const leer = async (recurso: string): Promise<string> => {
      const r = await page.request.get(`${api}/${recurso}`, {
        headers: { Accept: 'application/json' },
      })
      // Sin curso académico, los recursos de `acad` dan 404 (#815): es «faltan los datos», no un fallo del acceso.
      expect([200, 404], `GET ${recurso}`).toContain(r.status())

      return r.status() === 200 ? JSON.stringify(await r.json()) : ''
    }
    const datos = {
      cursoActivo: /"code":"2026-2027"[^}]*"status":"activo"/.test(await leer('academic-years')),
      marco: (await leer('timetable-frames')).includes('Jornada ordinaria'),
      grupo: (await leer('groups')).includes('2.º ESO A'),
    }
    expect(
      datos,
      'Faltan los datos que deja acad-timetable.spec.ts (curso 2026-2027 activo, marco «Jornada ordinaria», grupo «2.º ESO A»): este spec debe correr después de él en la suite acad-timetable; no los crea.',
    ).toEqual({ cursoActivo: true, marco: true, grupo: true })

    let fichaUrl = ''
    let permisosUrl = ''

    for (const tema of TEMAS) {
      await aplicarTema(page, tema)

      // 2. Panel de inicio.
      await page.goto('/')
      await expect(page.getByRole('heading', { level: 1, name: /^Hola, / })).toBeVisible()
      await capturar(page, 'inicio', tema)

      // 3. Listado de usuarios con el menú de columnas abierto.
      await page.goto('/administracion/usuarios')
      await expect(page.getByRole('heading', { level: 1, name: 'Usuarios' })).toBeVisible()
      await expect(page.locator('table')).toBeVisible()
      await page.getByRole('button', { name: 'Columnas', exact: true }).click()
      await expect(page.getByRole('menu')).toBeVisible()
      await capturar(page, 'usuarios-menu', tema)
      await page.keyboard.press('Escape')

      // 4. Diálogo de confirmación «Dar de baja», cancelado.
      if (fichaUrl === '') {
        await page
          .getByRole('searchbox', { name: 'Buscar' })
          .fill(process.env.E2E_TARGET_EMAIL ?? '')
        await page
          .getByRole('row', { name: new RegExp(process.env.E2E_TARGET_EMAIL ?? '') })
          .getByRole('link')
          .first()
          .click()
        await expect(page).toHaveURL(/\/administracion\/usuarios\/[^/]+$/)
        fichaUrl = new URL(page.url()).pathname
      } else {
        await page.goto(fichaUrl)
      }
      await expect(page.getByRole('heading', { level: 1, name: 'Daniel Docente' })).toBeVisible()
      await page.getByRole('button', { name: 'Dar de baja', exact: true }).click()
      const dialogo = page.getByRole('alertdialog')
      await expect(dialogo).toBeVisible()
      await capturar(page, 'dialogo-confirmacion', tema)
      await comprobarSinDesborde(page, MANIFIESTO.viewport.ancho)
      await alargarTextos(page)
      await comprobarSinDesborde(page, MANIFIESTO.viewport.ancho)
      await page.setViewportSize({ width: 320, height: 640 })
      await comprobarSinDesborde(page, 320)
      await page.setViewportSize({
        width: MANIFIESTO.viewport.ancho,
        height: MANIFIESTO.viewport.alto,
      })
      await dialogo.getByRole('button', { name: 'Cancelar' }).click()
      await expect(dialogo).toBeHidden()

      // 5. Formulario de ajustes.
      await page.goto('/administracion/centro')
      await expect(
        page.getByRole('heading', { level: 1, name: 'Configuración del centro' }),
      ).toBeVisible()
      await capturar(page, 'ajustes', tema)

      // 6. Matriz de permisos de un rol predefinido.
      if (permisosUrl === '') {
        await page.goto('/administracion/roles')
        await expect(page.getByRole('heading', { level: 1, name: 'Roles' })).toBeVisible()
        const href = await page
          .locator('table a[href^="/administracion/roles/"]')
          .first()
          .getAttribute('href')
        permisosUrl = `${href}/permisos`
      }
      await page.goto(permisosUrl)
      await expect(page).toHaveURL(/\/administracion\/roles\/[^/]+\/permisos$/)
      await expect(page.getByRole('heading', { level: 1, name: /^Concesiones de/ })).toBeVisible()
      await capturar(page, 'permisos', tema)

      // 7. Horarios: rejilla del grupo «2.º ESO A», elegido de forma explícita.
      await page.goto('/academico/horarios')
      await expect(page.getByRole('heading', { level: 1, name: 'Horarios' })).toBeVisible()
      await page.getByLabel(/^Grupo$/).click()
      await page.getByRole('option', { name: /2\.º ESO A/ }).press('Enter')
      await expect(page.locator('[data-cell="0-0"]')).toBeVisible()
      await expect(page.locator('[data-cell="0-0"]')).toContainText('Matemáticas')
      await capturar(page, 'horarios', tema)
    }

    // CA-E2ECI-55: sin escrituras propias; solo el POST del acceso.
    expect(escrituras).toEqual(['POST /api/v1/auth/session'])
  })
})
