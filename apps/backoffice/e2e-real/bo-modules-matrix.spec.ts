/**
 * `REQ-BO-002`: matriz de módulos de un centro (`CA-BOUI-030`), contratar con vista previa y `cascade` desmarcado
 * (`CA-BOUI-031`, `RN-BO-67`) y descontratar con reautenticación, contratar sin ella (`CA-BOUI-032`).
 */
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

test('CA-BOUI-030, CA-BOUI-031 y CA-BOUI-032 (REQ-BO-002): matriz, contratación con vista previa y descontratación reautenticada', async ({
  page,
}) => {
  test.setTimeout(240_000)

  const creator = account('superadmin')
  const who = account('operaciones')
  const slug = uniqueSlug()

  await signIn(page, creator)
  const id = await createActiveTenant(page, creator, { name: `Centro Ficticio ${slug}`, slug })

  // Sesión nueva, sin reautenticación reciente.
  await signOut(page)
  await signIn(page, who)
  await page.goto(`/centros/${id}`)
  await page.getByTestId('tenant-modules-link').click()
  await expect(page).toHaveURL(new RegExp(`/centros/${id}/modulos$`))

  // CA-BOUI-030: esenciales bloqueados en las dos direcciones; dependencias señaladas.
  for (const code of ['core', 'auth']) {
    await expect(page.getByTestId(`module-state-${code}`)).toHaveText('Esencial')
    await expect(page.getByTestId(`module-locked-${code}`)).toBeVisible()
    await expect(page.getByTestId(`module-contract-${code}`)).toHaveCount(0)
    await expect(page.getByTestId(`module-decontract-${code}`)).toHaveCount(0)
  }

  await expect(page.getByTestId('module-dependencies-asistencia')).toContainText(
    'Requiere contratar:',
  )
  await expect(page.getByTestId('module-dependencies-curso')).toContainText('De él dependen:')

  const reauth = page.getByTestId('reauth-dialog')

  // CA-BOUI-031: vista previa con arrastre e impacto, `cascade` desmarcado; sin marcarlo, `409` con los códigos.
  await page.getByTestId('module-contract-asistencia').click()
  await expect(page.getByTestId('preview-cascaded')).toContainText('Unidad familiar')
  await expect(page.getByTestId('preview-users')).toBeVisible()
  await expect(page.getByTestId('module-cascade')).not.toBeChecked()

  const form = page.getByTestId('module-form')

  await page.locator('#module-reason').fill('Contratación sintética de E2E')
  await form.getByRole('button', { name: 'Contratar', exact: true }).click()
  await expect(form.getByRole('alert').last()).toContainText('fam_unit')
  await expect(form.getByRole('alert').last()).toContainText('alum')
  expect((await moduleStates(page, id)).asistencia).toBe('no_contratado')

  // CA-BOUI-032: contratar no pide reautenticar.
  await page.getByTestId('module-cascade').check()
  await expect(page.getByTestId('preview-contract')).toContainText('Asistencia')
  await form.getByRole('button', { name: 'Contratar', exact: true }).click()
  await expect(page.getByTestId('module-applied')).toContainText('Asistencia: contratado')
  await expect(page.getByTestId('module-applied')).toContainText('(por arrastre)')
  await expect(reauth).toBeHidden()
  await expect(page.getByTestId('module-state-asistencia')).toHaveText('Contratado')
  await expect(page.getByTestId('module-reason-asistencia')).toHaveText(
    'Contratación sintética de E2E',
  )

  // Descontratar sí: cancelar no cambia nada.
  await page.getByTestId('module-decontract-asistencia').click()
  await expect(page.getByTestId('preview-decontract')).toContainText('Asistencia')
  await page.locator('#module-reason').fill('Descontratación sintética de E2E')
  await form.getByRole('button', { name: 'Descontratar', exact: true }).click()
  await expect(reauth).toBeVisible()
  await reauth.getByRole('button', { name: 'Cancelar' }).click()
  await expect(form.getByRole('alert').last()).toContainText('No se ha hecho ningún cambio')
  expect((await moduleStates(page, id)).asistencia).toBe('contratado')

  await form.getByRole('button', { name: 'Descontratar', exact: true }).click()
  await confirmIdentity(page, who)
  await expect(page.getByTestId('module-applied')).toContainText('Asistencia: descontratado')
  await expect(page.getByTestId('module-state-asistencia')).toHaveText('No contratado')
  expect((await moduleStates(page, id)).asistencia).toBe('no_contratado')
})
