/**
 * `REQ-BO-001` y `REQ-BO-007`: eliminar un centro exige el nombre exacto (`CA-BOUI-022`, `RN-BO-18`) y la aprobación de un segundo
 * superadministrador reautenticado (`CA-BOUI-023`, `RN-BO-19`), que ve el `payload` congelado antes de aprobar (`CA-BOUI-024`).
 */
import type { Locator, Page } from '@playwright/test'

import {
  account,
  api,
  confirmIdentity,
  createActiveTenant,
  expect,
  signIn,
  signOut,
  test,
  uniqueSlug,
  type Account,
} from './support/fixtures'

/** La reautenticación solo se pide si la anterior ya no es reciente: se confirma si aparece el diálogo. */
async function confirmIfAsked(page: Page, who: Account, outcome: Locator): Promise<void> {
  const dialog = page.getByTestId('reauth-dialog')

  await expect(dialog.or(outcome).first()).toBeVisible()

  if (await dialog.isVisible()) {
    await confirmIdentity(page, who)
  }

  await expect(outcome).toBeVisible()
}

/** Solicitudes de eliminación del centro, leídas de la API real. */
async function requestsFor(page: Page, tenantId: string): Promise<string[]> {
  const { body } = await api(
    page,
    'GET',
    '/dual-authorizations?action=tenant.eliminar&per_page=100',
  )

  return (body as { data: { public_id: string; payload: { tenant_public_id?: string } }[] }).data
    .filter((item) => item.payload.tenant_public_id === tenantId)
    .map((item) => item.public_id)
}

test('CA-BOUI-022, CA-BOUI-023 y CA-BOUI-024 (REQ-BO-001, REQ-BO-007): eliminar un centro exige nombre exacto y segundo administrador', async ({
  page,
}) => {
  test.setTimeout(240_000)

  const requester = account('superadmin')
  const approver = account('superadmin2')
  const slug = uniqueSlug()
  const name = `Centro Ficticio ${slug}`

  await signIn(page, requester)
  const id = await createActiveTenant(page, requester, { name, slug })

  await page.goto(`/centros/${id}`)
  await page.getByTestId('transition-close').click()
  await page.locator('#transition-reason').fill('Baja sintética de E2E')
  await page.getByTestId('transition-form').getByRole('button', { name: 'Dar de baja' }).click()
  await confirmIfAsked(page, requester, page.getByTestId('transition-delete'))
  await expect(page.getByTestId('tenant-status')).toHaveText('En baja')

  // CA-BOUI-022: nombre distinto → `422` en el campo y ninguna solicitud.
  const submit = page.getByTestId('transition-form').getByRole('button', { name: 'Eliminar' })

  await page.getByTestId('transition-delete').click()
  await page.locator('#transition-reason').fill('Eliminación sintética de E2E')
  await page.locator('#transition-confirmation').fill(`${name} (otro)`)
  await submit.click()
  await confirmIfAsked(page, requester, page.locator('#transition-confirmation-error'))
  expect(await requestsFor(page, id)).toEqual([])

  // Nombre exacto → pendiente, y el centro sigue en baja.
  await page.locator('#transition-confirmation').fill(name)
  await submit.click()
  await confirmIfAsked(page, requester, page.getByTestId('transition-pending-link'))
  await expect(page.getByText('Pendiente de un segundo administrador')).toBeVisible()
  await expect(page.getByTestId('tenant-status')).toHaveText('En baja')

  const requests = await requestsFor(page, id)

  expect(requests).toHaveLength(1)
  await page.getByTestId('transition-pending-link').click()
  await expect(page).toHaveURL(new RegExp(`/autorizaciones/${requests[0]}$`))

  // CA-BOUI-024: el `payload` congelado, completo y antes del botón.
  const payload = page.getByTestId('authorization-payload')
  const approve = page.getByTestId('resolution-form').getByRole('button', { name: 'Aprobar' })

  await expect(payload).toBeVisible()
  expect(JSON.parse(await payload.innerText())).toEqual({
    tenant_public_id: id,
    closing_event: expect.any(String),
  })
  // Issue #974: quien aprueba ve qué centro es, no solo su identificador.
  await expect(page.getByTestId('authorization-tenant')).toHaveText(`${name} (${slug})`)
  expect((await payload.boundingBox())!.y).toBeLessThan((await approve.boundingBox())!.y)

  // CA-BOUI-023: el solicitante no puede aprobar.
  const sameActor = page
    .getByRole('alert')
    .filter({ hasText: 'Quien aprueba una solicitud no puede ser quien la solicitó.' })

  await approve.click()
  await confirmIfAsked(page, requester, sameActor)
  await expect(page.getByTestId('authorization-status')).toHaveText('Pendiente')

  // Issue #971 (RN-BO-112): una cuenta que el solicitante dio de alta tampoco puede aprobarla.
  const derived = account('derivado')
  const related = page.getByRole('alert').filter({
    hasText:
      'Quien creó o restableció una cuenta, y esa cuenta, no pueden aprobarse solicitudes entre sí.',
  })

  await signOut(page)
  await signIn(page, derived)
  await page.goto(`/autorizaciones/${requests[0]}`)
  await approve.click()
  await confirmIfAsked(page, derived, related)
  await expect(page.getByTestId('authorization-status')).toHaveText('Pendiente')

  // Un segundo superadministrador la encuentra en la bandeja y la aprueba.
  await signOut(page)
  await signIn(page, approver)
  await page.getByRole('link', { name: 'Autorizaciones' }).click()
  await page.goto('/autorizaciones?status=pendiente')
  await page.locator(`a[href="/autorizaciones/${requests[0]}"]`).click()
  await expect(payload).toContainText(id)
  await approve.click()
  await confirmIfAsked(page, approver, page.getByText('Solicitud aprobada.'))
  await expect(page.getByTestId('authorization-status')).toHaveText('Ejecutada')

  await page.goto(`/centros/${id}`)
  await expect(page.getByTestId('tenant-status')).toHaveText('Eliminado')
  // #1098: un centro eliminado no ofrece editarlo ni cambiar su identificador.
  await expect(page.locator('#edit-name')).toHaveCount(0)
  await expect(page.locator('#slug-new')).toHaveCount(0)
})
