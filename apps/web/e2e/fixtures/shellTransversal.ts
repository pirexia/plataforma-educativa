import { test, expect, type Browser, type BrowserContext, type Page } from '@playwright/test'
import { RealSession } from './realSession'

/**
 * `CA-E2ECI-39`, `-40` y `-41` (`docs/proceso/e2e-real-ci.md §9.4`, `E2E-CI-d5`): comprobaciones transversales del *shell* contra la
 * API real y el navegador real. Cada módulo las registra con una de sus pantallas (`registerShellTransversalTests`):
 * idioma (menú y título en en/de/fr, persistente tras recargar), tema claro/oscuro sin errores de consola y 320 px.
 *
 * El idioma sale de `person.locale` (`PATCH /me`, selector del menú de usuario): el test lo cambia por la interfaz y SIEMPRE lo
 * restaura a es-ES por la API (`finally`), igual que el valor fiscal que restauran otros specs de `core`. El tema vive en
 * `localStorage` (`plataforma.color-mode`) y no toca al usuario.
 */
export type Locale = 'es-ES' | 'en' | 'de' | 'fr'

export interface ShellScreen {
  /** Módulo (solo para el nombre del test). */
  module: string
  path: string
  /** Título de la pantalla = entrada del menú, por idioma (`<module>.nav.*` y `<module>.*.title`). */
  names: Record<Locale, string>
}

const BASE_URL = process.env.E2E_BASE_URL ?? 'http://demo.plataforma.test:5173'
const SLUG = 'demo'

const NAV_LABEL: Record<Locale, string> = {
  'es-ES': 'Navegación principal',
  en: 'Main navigation',
  de: 'Hauptnavigation',
  fr: 'Navigation principale',
}
const MENU_TRIGGER: Record<Locale, string> = {
  'es-ES': 'Menú de usuario',
  en: 'User menu',
  de: 'Benutzermenü',
  fr: 'Menu utilisateur',
}
const OPEN_MENU: Record<Locale, string> = {
  'es-ES': 'Abrir menú',
  en: 'Open menu',
  de: 'Menü öffnen',
  fr: 'Ouvrir le menu',
}
/** Nombre del idioma en su propio idioma (igual en todos los ficheros de idioma). */
const LOCALE_ITEM: Record<Locale, string> = {
  'es-ES': 'Español',
  en: 'English',
  de: 'Deutsch',
  fr: 'Français',
}
const DARK_ITEM: Record<Locale, string> = {
  'es-ES': 'Oscuro',
  en: 'Dark',
  de: 'Dunkel',
  fr: 'Sombre',
}
const LIGHT_ITEM: Record<Locale, string> = {
  'es-ES': 'Claro',
  en: 'Light',
  de: 'Hell',
  fr: 'Clair',
}

/** Acceso por la pantalla de entrada (UI real); devuelve el estado de sesión para reutilizarlo sin volver a entrar. */
async function loginState(browser: Browser, email: string, password: string) {
  const context = await browser.newContext({ baseURL: BASE_URL })
  const page = await context.newPage()

  await page.goto('/entrar')
  await page.getByLabel(/correo/i).fill(email)
  await page.getByLabel(/contraseña/i).fill(password)
  await page.getByRole('button', { name: /entrar|acceder/i }).click()
  await expect(page).not.toHaveURL(/\/entrar/)

  const state = await context.storageState()

  await context.close()

  return state
}

/** Entrada del menú de la pantalla: por nombre y por `href` (en francés «Inicio» e «Conserjería» se llaman igual: «Accueil»). */
function navLink(page: Page, navName: string, screen: ShellScreen, name: string) {
  return page
    .getByRole('navigation', { name: navName, exact: true })
    .getByRole('link', { name, exact: true })
    .and(page.locator(`a[href="${screen.path}"]`))
}

async function expectScreenIn(page: Page, screen: ShellScreen, locale: Locale): Promise<void> {
  const name = screen.names[locale]

  await expect(page.getByRole('heading', { level: 1, name, exact: true })).toBeVisible()
  await expect(navLink(page, NAV_LABEL[locale], screen, name)).toBeVisible()
}

async function restoreSpanish(admin: RealSession): Promise<void> {
  await admin.json('PATCH', 'me', 200, { person: { locale: 'es-ES' } })
}

export function registerShellTransversalTests(
  label: string,
  screens: ShellScreen[],
  credentials: () => { email: string; password: string },
  { narrow, noConsole = [] }: { narrow: ShellScreen[]; noConsole?: ShellScreen[] },
): void {
  test.describe(`${label}: idioma, tema y 320 px del shell contra la API real`, () => {
    test.skip(
      process.env.E2E_REAL_API !== '1',
      'Necesita la API real: ejecútalo con `npm run test:e2e:real` (apps/web/scripts/e2e-real-api.sh).',
    )

    let state: Awaited<ReturnType<typeof loginState>>

    // El centro de pruebas solo tiene `es-ES` activo (valor por defecto de `tenant_settings`): el selector de idioma no ofrecería en/de/fr.
    // Se activan los cuatro para el test de idioma y se restaura la lista original al terminar (`afterAll`).
    let admin: RealSession
    let originalLocales: string[]

    test.beforeAll(async ({ browser }) => {
      const { email, password } = credentials()

      state = await loginState(browser, email, password)
      // Una sola sesión HTTP de administrador para todo el describe: el límite de accesos es de 5 por minuto y correo.
      admin = await RealSession.login(SLUG, email, password)

      const regional = (await admin.json('GET', 'tenant/settings', 200)).regional as {
        active_locales: string[]
      }

      originalLocales = regional.active_locales
      await admin.json('PATCH', 'tenant/settings', 200, {
        regional: { active_locales: ['es-ES', 'en', 'de', 'fr'] },
      })
    })

    test.afterAll(async () => {
      if (!admin) return

      try {
        await admin.json('PATCH', 'tenant/settings', 200, {
          regional: { active_locales: originalLocales },
        })
      } finally {
        await admin.dispose()
      }
    })

    async function open(
      browser: Browser,
      width = 1280,
    ): Promise<{ context: BrowserContext; page: Page }> {
      const context = await browser.newContext({
        baseURL: BASE_URL,
        storageState: state,
        viewport: { width, height: 800 },
      })

      return { context, page: await context.newPage() }
    }

    test(`CA-E2ECI-39: el idioma en/de/fr cambia el menú y el título y persiste tras recargar (${label})`, async ({
      browser,
    }) => {
      // Cuatro idiomas por varias pantallas con navegación completa: más de los 30 s por defecto.
      test.setTimeout(120_000)

      const { context, page } = await open(browser)

      try {
        await page.goto(screens[0].path)
        await expectScreenIn(page, screens[0], 'es-ES')

        let current: Locale = 'es-ES'

        for (const locale of ['en', 'de', 'fr'] as const) {
          await page.getByRole('button', { name: MENU_TRIGGER[current] }).click()
          await page.getByRole('menuitemradio', { name: LOCALE_ITEM[locale], exact: true }).click()
          await page.keyboard.press('Escape')
          current = locale

          // El menú y el título cambian de idioma sin recargar, en cada pantalla, y se mantienen tras recargar (`person.locale`).
          for (const screen of screens) {
            await page.goto(screen.path)
            await expectScreenIn(page, screen, locale)
          }

          await page.reload()
          await expectScreenIn(page, screens[screens.length - 1], locale)
        }
      } finally {
        await context.close()
        await restoreSpanish(admin)
      }
    })

    test(`CA-E2ECI-40: el tema claro/oscuro se aplica sin errores en la consola (${label})`, async ({
      browser,
    }) => {
      const { context, page } = await open(browser)
      const errors: string[] = []

      page.on('console', (message) => {
        if (message.type() === 'error') {
          errors.push(`console: ${message.text()} (${message.location().url})`)
        }
      })
      page.on('pageerror', (error) => errors.push(`pageerror: ${error.message}`))

      try {
        for (const screen of screens.filter((candidate) => !noConsole.includes(candidate))) {
          await page.goto(screen.path)
          await expectScreenIn(page, screen, 'es-ES')

          await page.getByRole('button', { name: MENU_TRIGGER['es-ES'] }).click()
          await page.getByRole('menuitemradio', { name: DARK_ITEM['es-ES'] }).click()
          await page.keyboard.press('Escape')
          await expect(page.locator('html')).toHaveClass(/(^|\s)dark(\s|$)/)

          await page.getByRole('button', { name: MENU_TRIGGER['es-ES'] }).click()
          await page.getByRole('menuitemradio', { name: LIGHT_ITEM['es-ES'] }).click()
          await page.keyboard.press('Escape')
          await expect(page.locator('html')).not.toHaveClass(/(^|\s)dark(\s|$)/)
        }

        expect(errors, 'errores de consola al conmutar el tema').toEqual([])
      } finally {
        await context.close()
      }
    })

    for (const screen of narrow) {
      test(`CA-E2ECI-41: ${screen.path} a 320 px: menú accesible y sin desplazamiento horizontal (${screen.module})`, async ({
        browser,
      }) => {
        const { context, page } = await open(browser, 320)

        try {
          await page.goto(screen.path)
          await expect(
            page.getByRole('heading', { level: 1, name: screen.names['es-ES'], exact: true }),
          ).toBeVisible()

          // El menú lateral pasa a un cajón: el botón es accesible y abre la navegación con la entrada de la pantalla.
          await page.getByRole('button', { name: OPEN_MENU['es-ES'] }).click()
          await expect(
            navLink(page, NAV_LABEL['es-ES'], screen, screen.names['es-ES']),
          ).toBeVisible()
          await page.keyboard.press('Escape')

          const overflow = await page.evaluate(() => ({
            scroll: document.documentElement.scrollWidth,
            client: document.documentElement.clientWidth,
          }))

          expect(overflow.scroll).toBeLessThanOrEqual(overflow.client)
        } finally {
          await context.close()
        }
      })
    }
  })
}
