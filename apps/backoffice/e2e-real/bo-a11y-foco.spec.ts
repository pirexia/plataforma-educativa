/**
 * `REQ-BO-007`, `CA-BOUI-015` (#932): foco y reflow en un navegador real, sin herramienta de análisis. El foco no cae en `body`
 * al cerrar un panel o fallar un envío, queda atrapado en el diálogo y vuelve a su origen; a 320 px no hay desplazamiento
 * horizontal de página.
 */
import type { Locator, Page } from '@playwright/test'

import {
  account,
  confirmIdentity,
  createActiveTenant,
  expect,
  signIn,
  test,
  uniqueSlug,
} from './support/fixtures'

const onBody = (page: Page) => page.evaluate(() => document.activeElement === document.body)

async function press(control: Locator): Promise<void> {
  await control.focus()
  await control.press('Enter')
}

async function expectNoHorizontalScroll(page: Page, screen: string): Promise<void> {
  const size = page.viewportSize()!

  await page.setViewportSize({ width: 320, height: 700 })
  await expect
    .poll(
      () =>
        page.evaluate(
          () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
        ),
      { message: `desplazamiento horizontal a 320 px en ${screen}` },
    )
    .toBeLessThanOrEqual(0)
  await page.setViewportSize(size)
}

test('CA-BOUI-015 (REQ-BO-007): un envío fallido en el acceso no deja el foco en body', async ({
  page,
}) => {
  await page.goto('/entrar')

  const submit = page.getByRole('button', { name: 'Entrar', exact: true })

  await press(submit)
  await expect(page.locator('#login-email')).toHaveAttribute('aria-invalid', 'true')
  await expect(submit).toBeFocused()

  // Mientras envía, el botón sigue enfocado y se ve atenuado (la respuesta se retiene).
  let release = () => {}

  await page.route('**/api/platform/v1/auth/session', async (route) => {
    await new Promise<void>((resolve) => (release = resolve))
    await route.continue()
  })
  await press(submit)
  await expect(submit).toHaveAttribute('aria-disabled', 'true')
  await expect(submit).toHaveCSS('opacity', '0.5')
  await expect(submit).toBeFocused()
  release()
  await expect(submit).not.toHaveAttribute('aria-disabled')
  await expectNoHorizontalScroll(page, 'acceso')
})

test('CA-BOUI-015 (REQ-BO-007, REQ-BO-001): el foco se conserva en paneles y diálogos y no hay scroll horizontal a 320 px', async ({
  page,
}) => {
  test.setTimeout(240_000)

  const who = account('superadmin')
  const slug = uniqueSlug()
  const name = `Centro Ficticio con un nombre deliberadamente largo ${slug}`

  await signIn(page, who)

  const id = await createActiveTenant(page, who, { name, slug })

  await page.goto(`/centros/${id}`)

  const suspend = page.getByTestId('transition-suspend')
  const transition = page.getByTestId('transition-form')

  await press(suspend)
  await expect(page.locator('#transition-reason')).toBeFocused()
  await press(transition.getByRole('button', { name: 'Cancelar' }))
  await expect(suspend).toBeFocused()

  await press(page.getByTestId('clone-open'))
  await expect(page.locator('#clone-name')).toBeFocused()
  await press(page.getByTestId('clone-form').getByRole('button', { name: 'Cancelar' }))
  await expect(page.getByTestId('clone-open')).toBeFocused()

  await press(suspend)
  await page.locator('#transition-reason').fill('Suspensión sintética de E2E')
  await press(transition.getByRole('button', { name: 'Suspender' }))

  const reactivate = page.getByTestId('transition-reactivate')
  const dialog = page.getByTestId('reauth-dialog')

  await expect(dialog.or(reactivate).first()).toBeVisible()

  if (await dialog.isVisible()) {
    await confirmIdentity(page, who)
  }

  await expect(reactivate).toBeVisible()
  await expect(
    page.locator('section[aria-labelledby="tenant-transitions-title"] [role="status"]'),
  ).toBeFocused()
  await expectNoHorizontalScroll(page, 'ficha del centro')

  await page.goto(`/centros/${id}/modulos`)

  const contract = page.locator('[data-testid^="module-contract-"]').first()

  await press(contract)
  await expect(page.locator('#module-form-title')).toBeFocused()
  await press(page.getByTestId('module-form').getByRole('button', { name: 'Cancelar' }))
  await expect(contract).toBeFocused()
  await expectNoHorizontalScroll(page, 'módulos')

  // Menú emergente: el foco no sale de él con Tab (el resto queda oculto para el lector mientras está abierto).
  await page.goto('/centros')

  const columns = page.getByRole('button', { name: 'Columnas' })

  await press(columns)
  await expect(page.getByRole('menu')).toBeVisible()

  for (let i = 0; i < 4; i++) {
    await page.keyboard.press('Tab')
    expect(
      await page.evaluate(() => document.activeElement?.closest('[aria-hidden="true"]') ?? null),
    ).toBeNull()
    expect(await onBody(page)).toBe(false)
  }

  await page.keyboard.press('Escape')
  await expect(columns).toBeFocused()
  await expectNoHorizontalScroll(page, 'inventario')

  // Diálogo de reautenticación: foco atrapado y devuelto al cerrar. Sesión nueva para que vuelva a pedirse.
  await page.context().clearCookies()
  await signIn(page, account('superadmin2'))
  await page.goto('/lista-blanca')
  await page.locator('#ip-cidr').fill('203.0.113.0/24')
  await page.locator('#ip-description').fill('Entrada sintética')

  const add = page.locator('[data-testid="ip-add-form"] button[type="submit"]')

  await press(add)
  await expect(dialog).toBeVisible()
  await expect(page.locator('#reauth-password')).toBeFocused()

  await page.setViewportSize({ width: 320, height: 500 })

  for (let i = 0; i < 8; i++) {
    await page.keyboard.press('Tab')
    expect(
      await dialog.evaluate((element) => element.contains(document.activeElement)),
      'el foco sigue dentro del diálogo',
    ).toBe(true)
  }

  await page.keyboard.press('Escape')
  await expect(dialog).toBeHidden()
  await expect(add).toBeFocused()
})
