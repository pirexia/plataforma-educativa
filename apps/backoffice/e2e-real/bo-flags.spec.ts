/**
 * `REQ-BO-005`: editor de reglas con el conjunto completo, reautenticación e `impact` (`CA-BOUI-040`), interruptor sin
 * reautenticar al apagar y con ella al encender (`CA-BOUI-041`) y *flags* de un centro con `matched_by` traducido
 * (`CA-BOUI-042`). Los dos *flags* los siembra `E2ePlatformSeed` (ningún módulo declara ninguno todavía).
 */
import type { Page } from '@playwright/test'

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
} from './support/fixtures'

const FLAG = 'e2e.bo_alfa'
const OTHER = 'e2e.bo_beta'

interface Rule {
  scope_type: string
  percentage: number | null
  role_code: string | null
}

async function rulesOf(page: Page): Promise<Rule[]> {
  const { status, body } = await api(page, 'GET', `/feature-flags/${FLAG}`)

  expect(status).toBe(200)

  return (body as { data: { rules: Rule[] } }).data.rules
}

const summary = (rules: Rule[]) =>
  rules.map((rule) => [rule.scope_type, rule.percentage, rule.role_code]).sort()

test('CA-BOUI-040, CA-BOUI-041 y CA-BOUI-042 (REQ-BO-005): reglas completas, interruptor asimétrico y motivo de la decisión', async ({
  page,
}) => {
  test.setTimeout(300_000)

  const creator = account('superadmin')
  const who = account('operaciones')
  const slug = uniqueSlug()

  await signIn(page, creator)

  // #1029: cada regla solo admite la columna de su eje.
  const misaligned = await api(page, 'POST', `/feature-flags/${FLAG}/rules/preview`, {
    rules: [{ scope_type: 'global', tenant_public_id: '01J00000000000000000000000' }],
  })
  expect(misaligned.status).toBe(422)
  const id = await createActiveTenant(page, creator, { name: `Centro Ficticio ${slug}`, slug })

  // Sesión nueva, sin reautenticación reciente.
  await signOut(page)
  await signIn(page, who)

  // P-50: catálogo y detalle.
  await page.getByRole('navigation').getByRole('link', { name: 'Feature flags' }).click()
  await expect(page.getByRole('link', { name: OTHER })).toBeVisible()
  await page.getByRole('link', { name: FLAG }).click()
  await expect(page).toHaveURL(new RegExp(`/flags/${FLAG.replace('.', '\\.')}$`))
  await expect(page.getByTestId('rules-empty')).toBeVisible()

  const reauth = page.getByTestId('reauth-dialog')
  const form = page.getByTestId('flag-rules-form')
  const scope = page.getByTestId('rule-new-scope')

  // CA-BOUI-040: dos reglas, vista previa, guardado reautenticado con `impact`.
  await scope.selectOption('early_adopters')
  await page.getByTestId('rule-add').click()
  await scope.selectOption('role')
  await page.getByTestId('rule-add').click()
  await page.getByTestId('rule-1').getByRole('textbox').fill('docente')
  await page.getByTestId('rules-preview').click()
  await expect(page.getByTestId('impact-roles')).toHaveText('docente')
  await expect(page.getByTestId('impact-exposed')).toBeVisible()
  // #1030: sin reglas previas no se oculta a nadie, y no se confunde con «demasiados».
  await expect(page.getByTestId('impact-newly-hidden')).toHaveText('Ninguno')
  expect(await rulesOf(page)).toEqual([])

  await page.locator('#flag-rules-reason').fill('  Piloto sintético de E2E  ')
  await page.getByTestId('rules-save').click()
  await confirmIdentity(page, who)
  await expect(page.getByTestId('rules-saved')).toBeVisible()
  await expect(form.getByTestId('impact-exposed')).toContainText(' de ')
  expect(summary(await rulesOf(page))).toEqual([
    ['early_adopters', null, null],
    ['role', null, 'docente'],
  ])

  // Cambiar una sola regla conserva las demás: se envía el conjunto completo.
  await scope.selectOption('percentage')
  await page.getByTestId('rule-add').click()
  await page.getByTestId('rule-2').getByRole('textbox').fill('0')
  await page.locator('#flag-rules-reason').fill('Porcentaje sintético')
  await page.getByTestId('rules-save').click()
  await expect(page.getByTestId('rules-saved')).toBeVisible()
  expect(summary(await rulesOf(page))).toEqual([
    ['early_adopters', null, null],
    ['percentage', 0, null],
    ['role', null, 'docente'],
  ])

  // CA-BOUI-041: apagar no pide reautenticar (sesión nueva: no hay confirmación reciente).
  await signOut(page)
  await signIn(page, who)
  await page.goto(`/flags/${FLAG}`)
  await page.getByTestId('flag-state-toggle').click()
  await page.locator('#flag-state-reason').fill('Incidencia sintética')
  await page.getByTestId('flag-state-form').getByRole('button', { name: 'Apagar' }).click()
  await expect(page.getByTestId('flag-state-notice')).toHaveText('Flag apagado.')
  await expect(reauth).toBeHidden()
  await expect(page.getByTestId('flag-status')).toHaveAttribute('data-status', 'forced_off')

  // Encender sí: cancelar no cambia nada.
  await page.getByTestId('flag-state-toggle').click()
  await page.locator('#flag-state-reason').fill('Corregida la incidencia')
  const turnOn = page
    .getByTestId('flag-state-form')
    .getByRole('button', { name: 'Volver a encender' })
  await turnOn.click()
  await expect(reauth).toBeVisible()
  await reauth.getByRole('button', { name: 'Cancelar' }).click()
  await expect(page.getByTestId('flag-state-form').getByRole('alert')).toContainText(
    'No se ha hecho ningún cambio',
  )
  await expect(page.getByTestId('flag-status')).toHaveAttribute('data-status', 'forced_off')
  await turnOn.click()
  await confirmIdentity(page, who)
  await expect(page.getByTestId('flag-status')).toHaveAttribute('data-status', 'activo')

  // CA-BOUI-042 y P-53: el motivo de cada flag, y la designación como centro piloto lo cambia.
  await page.goto(`/centros/${id}`)
  await page.getByTestId('tenant-flags-link').click()
  await expect(page.getByTestId(`matched-by-${OTHER}`)).toHaveText('Ninguna regla le aplica')

  await page.getByTestId('early-adopter-designate').click()
  await page.locator('#early-adopter-reason').fill('Acuerdo sintético de pilotaje')
  await page
    .getByTestId('early-adopter-form')
    .getByRole('button', { name: 'Designar como piloto' })
    .click()
  await expect(page.getByTestId('early-adopter-result')).toContainText('Centro piloto desde')
  // La regla de rol es un filtro: sin usuario, el centro está expuesto «solo para algunos roles».
  await expect(page.getByTestId(`matched-by-${FLAG}`)).toHaveText('Solo para algunos roles')

  await page.goto(`/flags/${FLAG}`)
  await page.getByRole('button', { name: 'Quitar la regla 2' }).click()
  await page.locator('#flag-rules-reason').fill('Retirada sintética del filtro de rol')
  await page.getByTestId('rules-save').click()
  await expect(page.getByTestId('rules-saved')).toBeVisible()
  expect(summary(await rulesOf(page))).toEqual([
    ['early_adopters', null, null],
    ['percentage', 0, null],
  ])
  await page.goto(`/centros/${id}/flags`)
  await expect(page.getByTestId(`matched-by-${FLAG}`)).toHaveText('Centro piloto')

  await page.getByTestId('early-adopter-remove').click()
  await page.locator('#early-adopter-reason').fill('Fin del pilotaje sintético')
  await page
    .getByTestId('early-adopter-form')
    .getByRole('button', { name: 'Retirar como piloto' })
    .click()
  await expect(page.getByTestId('early-adopter-result')).toHaveText('El centro ya no es piloto.')
  await expect(page.getByTestId(`matched-by-${FLAG}`)).toHaveText('Ninguna regla le aplica')
})
