/**
 * `REQ-BO-006`: métricas de plataforma (`CA-BOUI-036`): bajas y eliminaciones separadas, adopción con `of_tenants` y período
 * invertido rechazado. Se crea, se da de baja y se elimina un centro (dos superadministradores) para que las series no sean cero.
 */
import type { Page } from '@playwright/test'

import {
  account,
  api,
  createActiveTenant,
  expect,
  signIn,
  signOut,
  test,
  uniqueSlug,
  type Account,
} from './support/fixtures'
import { nextCode } from './support/totp'

async function reauthenticate(page: Page, who: Account): Promise<void> {
  const reply = await api(page, 'POST', '/auth/reauthenticate', {
    password: who.password,
    code: await nextCode(who.totp_secret!),
  })

  expect(reply.status).toBeLessThan(300)
}

test('CA-BOUI-036 (REQ-BO-006): series separadas, adopción con su denominador y período invertido', async ({
  page,
}) => {
  test.setTimeout(300_000)

  const requester = account('superadmin')
  const approver = account('superadmin2')
  const slug = uniqueSlug()
  const name = `Centro Ficticio ${slug}`

  await signIn(page, requester)
  const id = await createActiveTenant(page, requester, { name, slug })

  await reauthenticate(page, requester)
  const closed = await api(page, 'POST', `/tenants/${id}/transitions`, {
    to_status: 'en_baja',
    reason: 'Baja sintética de E2E',
  })

  expect(closed.status).toBe(200)
  const requested = await api(page, 'POST', `/tenants/${id}/transitions`, {
    to_status: 'eliminado',
    reason: 'Eliminación sintética de E2E',
    confirmation_name: name,
  })

  expect(requested.status).toBe(202)
  const authorization = (requested.body as { data: { public_id: string } }).data.public_id

  await signOut(page)
  await signIn(page, approver)
  await reauthenticate(page, approver)
  expect(
    (await api(page, 'POST', `/dual-authorizations/${authorization}/approval`, {})).status,
  ).toBe(200)

  await page.getByRole('link', { name: 'Métricas' }).click()
  await expect(page).toHaveURL(/\/metricas$/)

  const platform = (await api(page, 'GET', '/metrics/platform')).body as {
    created: number
    closed: number
    deleted: number
    tenants_by_status: Record<string, number>
  }
  const adoption = (await api(page, 'GET', '/metrics/module-adoption')).body as {
    of_tenants: number
    data: { module_code: string; essential: boolean; contracted_tenants?: number }[]
  }

  expect(platform.deleted).toBeGreaterThan(0)
  expect(platform.closed).toBeGreaterThan(0)
  await expect(page.getByTestId('metric-closed')).toHaveText(String(platform.closed))
  await expect(page.getByTestId('metric-deleted')).toHaveText(String(platform.deleted))
  await expect(page.getByTestId('metric-created')).toHaveText(String(platform.created))
  await expect(page.getByTestId('metric-status-eliminado')).toHaveText(
    String(platform.tenants_by_status.eliminado),
  )

  await expect(page.getByTestId('adoption-of-tenants')).toContainText(String(adoption.of_tenants))
  await expect(page.getByTestId('adoption-core')).toHaveText('No aplica: incluido siempre')

  const optional = adoption.data.find((row) => !row.essential)!

  await expect(page.getByTestId(`adoption-${optional.module_code}`)).toHaveText(
    `${optional.contracted_tenants} de ${adoption.of_tenants}`,
  )

  // Issue #1010: un período de un solo día incluye todo ese día (la SPA envía la fecha sola).
  const today = new Date().toISOString().slice(0, 10)

  await page.locator('#metrics-from').fill(today)
  await page.locator('#metrics-to').fill(today)
  await page.getByRole('button', { name: 'Aplicar período' }).click()
  await expect(page.getByTestId('metric-deleted')).not.toHaveText('0')

  // Período invertido.
  await page.locator('#metrics-from').fill('2026-12-20')
  await page.locator('#metrics-to').fill('2026-12-01')
  await page.getByRole('button', { name: 'Aplicar período' }).click()
  await expect(page.getByTestId('metrics-period').locator('#metrics-from-error')).toHaveText(
    'El principio del período no puede ser posterior al final.',
  )
  await expect(page.getByTestId('metric-closed')).toHaveCount(0)
})
