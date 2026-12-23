/**
 * `REQ-BO-002` (`CA-BOUI-033`, `RN-BO-79` a `-81`): operación masiva sobre una selección explícita del inventario. Contratar se
 * encola; descontratar solo crea una solicitud de doble autorización y **ningún** centro cambia hasta que se aprueba.
 */
import type { Page } from '@playwright/test'

import {
  account,
  confirmIdentity,
  createActiveTenant,
  expect,
  moduleStates,
  signIn,
  signOut,
  test,
  uniqueSlug,
} from './support/fixtures'

async function selectBoth(page: Page, tag: string, names: string[]): Promise<void> {
  await page.goto('/centros')
  await page.getByRole('searchbox', { name: 'Buscar' }).fill(tag)

  for (const name of names) {
    await page.getByRole('checkbox', { name: `Seleccionar ${name}` }).check()
  }

  await expect(page.getByTestId('tenants-selected')).toHaveText('2 centros seleccionados')
  await page.getByTestId('tenants-bulk').click()
  await expect(page).toHaveURL(/\/modulos\/operacion-masiva$/)

  for (const name of names) {
    await expect(page.getByTestId('rollout-tenants')).toContainText(name)
  }
}

async function states(page: Page, ids: string[]): Promise<string[]> {
  const result: string[] = []

  for (const id of ids) {
    result.push((await moduleStates(page, id)).fam_unit!)
  }

  return result
}

test('CA-BOUI-033 (REQ-BO-002): operación masiva con lista explícita y descontratación pendiente de un segundo administrador', async ({
  page,
}) => {
  test.setTimeout(300_000)

  const creator = account('superadmin')
  const who = account('operaciones')
  const approver = account('superadmin2')
  const tag = uniqueSlug()
  const names = [`Centro Ficticio ${tag} A`, `Centro Ficticio ${tag} B`]
  const ids: string[] = []

  await signIn(page, creator)

  for (const [index, name] of names.entries()) {
    ids.push(
      await createActiveTenant(page, creator, { name, slug: `${tag}-${index === 0 ? 'a' : 'b'}` }),
    )
  }

  await signOut(page)
  await signIn(page, who)

  // Contratar: se encola.
  await selectBoth(page, tag, names)
  await page.locator('#rollout-module').selectOption('fam_unit')
  await page.locator('#rollout-reason').fill('Contratación masiva sintética de E2E')
  await page.getByTestId('rollout-preview').click()
  await expect(page.getByTestId('rollout-affected')).toHaveText('Centros que cambiarían: 2 de 2.')
  await expect(page.getByTestId('rollout-skipped')).toHaveCount(0)
  await page.getByTestId('rollout-submit').click()
  await confirmIdentity(page, who)
  await expect(page.getByTestId('rollout-result')).toContainText('Operación encolada en 2 centros')
  await expect
    .poll(() => states(page, ids), { timeout: 60_000 })
    .toEqual(['contratado', 'contratado'])

  // Descontratar: solo una solicitud.
  await selectBoth(page, tag, names)
  await page.locator('#rollout-module').selectOption('fam_unit')
  await page.getByRole('radio', { name: 'Descontratar' }).check()
  await page.locator('#rollout-reason').fill('Descontratación masiva sintética de E2E')
  await page.getByTestId('rollout-preview').click()
  await expect(page.getByTestId('preview-decontract')).toContainText('Unidad familiar')
  await page.getByTestId('rollout-submit').click()

  const result = page.getByTestId('rollout-result')

  await expect(result).toContainText('Pendiente de un segundo administrador')
  await expect(result).not.toContainText('Operación encolada')

  const link = page.getByTestId('rollout-pending-link')
  const href = await link.getAttribute('href')

  await link.click()
  await expect(page.getByTestId('authorization-status')).toHaveText('Pendiente')
  await expect(page.getByTestId('authorization-payload')).toContainText(ids[0]!)
  await expect(page.getByTestId('authorization-payload')).toContainText(ids[1]!)

  // Margen para que un worker aplicara algo si se hubiera encolado.
  await page.waitForTimeout(5_000)
  expect(await states(page, ids)).toEqual(['contratado', 'contratado'])

  // La aprueba un segundo superadministrador: ahora sí cambian.
  await signOut(page)
  await signIn(page, approver)
  await page.goto(href!)

  const approve = page.getByTestId('resolution-form').getByRole('button', { name: 'Aprobar' })
  const approved = page.getByText('Solicitud aprobada.')
  const dialog = page.getByTestId('reauth-dialog')

  await approve.click()
  await expect(dialog.or(approved).first()).toBeVisible()

  if (await dialog.isVisible()) {
    await confirmIdentity(page, approver)
  }

  await expect(approved).toBeVisible()
  await expect
    .poll(() => states(page, ids), { timeout: 60_000 })
    .toEqual(['no_contratado', 'no_contratado'])
})
