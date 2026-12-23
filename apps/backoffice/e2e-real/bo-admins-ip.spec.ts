/**
 * `REQ-BO-007`: administradores de plataforma (`CA-BOUI-043`, `CA-BOUI-044`) y lista blanca de IP con el aviso previo al borrado
 * (`CA-BOUI-045`). La cuenta nueva y las entradas de la lista son sintéticas y la semilla las retira al terminar.
 */
import {
  account,
  api,
  confirmIdentity,
  expect,
  signIn,
  signOut,
  test,
  uniqueSlug,
} from './support/fixtures'

test('CA-BOUI-044 y CA-BOUI-043 (REQ-BO-007): alta con reautenticación, pendiente de invitación; ciclo de la cuenta y 409 propios', async ({
  page,
}) => {
  const who = account('superadmin')
  const email = `${uniqueSlug('e2e-bo-alta')}@example.com`
  const name = 'Administradora Sintética'

  await signIn(page, who)
  await page.getByRole('navigation').getByRole('link', { name: 'Administradores' }).click()
  await page.getByTestId('admin-new-link').click()
  await page.locator('#admin-email').fill(email)
  await page.locator('#admin-name').fill(name)
  await page.locator('#admin-role').selectOption('soporte')
  await page.locator('#admin-submit').click()
  // CA-BOUI-044: sensible, pide confirmar la identidad.
  await confirmIdentity(page, who)
  await expect(page.getByTestId('admin-created')).toContainText('no tiene contraseña utilizable')

  // El mismo correo otra vez: 422 en su campo (INV-010), sin segunda cuenta.
  await page.goto('/administradores/nuevo')
  await page.locator('#admin-email').fill(email.toUpperCase())
  await page.locator('#admin-name').fill(name)
  await page.locator('#admin-submit').click()
  await expect(page.locator('#admin-email-error')).toHaveText(
    'Ya existe un administrador de plataforma con ese correo.',
  )

  await page.goto('/administradores')
  await page.getByRole('searchbox', { name: 'Buscar' }).fill(email)
  const row = page.getByRole('row', { name: new RegExp(email) })
  await expect(row).toContainText('Pendiente de activación')
  await row.getByRole('link', { name }).click()
  await expect(page.getByTestId('admin-last-login')).toContainText('Pendiente de activación')
  await expect(page.getByTestId('admin-mfa')).toHaveText('No')

  // Edición (nombre e idioma), roles, suspender, reactivar, restablecer MFA y baja.
  await page.locator('#admin-edit-name').fill('Administradora Renombrada')
  await page.locator('#admin-edit-locale').selectOption('fr')
  await page.getByTestId('admin-edit-form').getByRole('button', { name: 'Guardar datos' }).click()
  await expect(page.getByTestId('admin-notice')).toHaveText('Datos guardados.')

  const roles = page.getByTestId('admin-roles-form')
  await roles.getByRole('checkbox', { name: 'Operaciones' }).check()
  await page.locator('#admin-roles-reason').fill('Rol sintético de E2E')
  await roles.getByRole('button', { name: 'Guardar roles' }).click()
  await expect(page.getByTestId('admin-roles')).toContainText('Operaciones')

  const form = page.getByTestId('admin-action-form')
  await page.getByTestId('admin-action-suspend').click()
  await page.locator('#admin-action-reason').fill('Suspensión sintética')
  await form.getByRole('button', { name: 'Suspender' }).click()
  await expect(page.getByTestId('admin-status')).toHaveAttribute('data-status', 'suspendido')
  await page.getByTestId('admin-action-reactivate').click()
  await page.locator('#admin-action-reason').fill('Reactivación sintética')
  await form.getByRole('button', { name: 'Reactivar' }).click()
  await expect(page.getByTestId('admin-status')).toHaveAttribute('data-status', 'activo')

  await page.getByTestId('admin-action-resetMfa').click()
  await form.getByRole('button', { name: 'Restablecer el segundo factor' }).click()
  await expect(page.getByTestId('admin-notice')).toHaveText('Segundo factor restablecido.')

  await page.getByTestId('admin-action-delete').click()
  await page.locator('#admin-action-reason').fill('Baja sintética')
  await form.getByRole('button', { name: 'Dar de baja' }).click()
  await expect(page.getByTestId('admin-notice')).toHaveText('Cuenta dada de baja.')
  await page.goto('/administradores')
  await page.getByRole('searchbox', { name: 'Buscar' }).fill(email)
  await expect(
    page
      .getByText('No hay administradores.')
      .or(page.getByText('Ningún resultado con estos filtros.')),
  ).toBeVisible()

  // CA-BOUI-043: sobre la propia cuenta, los roles, la suspensión y la baja son un 409.
  const me = (await api(page, 'GET', '/me')).body as { public_id: string }
  await page.goto(`/administradores/${me.public_id}`)
  const refusal = 'No puedes realizar esta operación sobre tu propia cuenta.'

  await roles.getByRole('checkbox', { name: 'Superadministrador' }).uncheck()
  await roles.getByRole('checkbox', { name: 'Soporte' }).check()
  await page.locator('#admin-roles-reason').fill('Intento sobre la propia cuenta')
  await roles.getByRole('button', { name: 'Guardar roles' }).click()
  await expect(roles.getByRole('alert')).toHaveText(refusal)

  await page.getByTestId('admin-action-suspend').click()
  await page.locator('#admin-action-reason').fill('Intento sobre la propia cuenta')
  await form.getByRole('button', { name: 'Suspender' }).click()
  await expect(form.getByRole('alert')).toHaveText(refusal)

  await page.reload()
  await expect(page.getByTestId('admin-roles')).toHaveText('Superadministrador')
  await expect(page.getByTestId('admin-status')).toHaveAttribute('data-status', 'activo')
})

test('CA-BOUI-045 (REQ-BO-007): la lista blanca avisa del autobloqueo antes de borrar', async ({
  page,
}) => {
  const who = account('superadmin2')
  // TEST-NET-2: no es el origen de nadie, así que añadir o borrar la entrada no afecta al acceso.
  const cidr = `198.51.100.${1 + Math.floor(Math.random() * 250)}/32`
  const description = `E2E backoffice (datos sintéticos) ${uniqueSlug('ui')}`

  await signIn(page, who)
  await page.getByRole('navigation').getByRole('link', { name: 'Lista blanca de IP' }).click()

  await page.locator('#ip-cidr').fill('192.0.2.1/24')
  await page.locator('#ip-description').fill(description)
  await page.getByTestId('ip-add-form').getByRole('button', { name: 'Añadir' }).click()
  // El alta es sensible: primero se confirma la identidad y el servidor rechaza los bits de host.
  await confirmIdentity(page, who)
  await expect(page.locator('#ip-cidr-error')).toContainText('sin bits de host')

  await page.locator('#ip-cidr').fill(cidr)
  await page.getByTestId('ip-add-form').getByRole('button', { name: 'Añadir' }).click()
  await expect(page.getByTestId('ip-notice')).toHaveText('Entrada añadida.')

  const entries = async () =>
    ((await api(page, 'GET', '/ip-allowlist?per_page=100')).body as { data: { cidr: string }[] })
      .data

  await page.getByTestId(`ip-remove-${cidr}`).click()
  await expect(page.getByTestId('ip-remove-warning')).toContainText(
    'No se comprueba si al retirar esta entrada',
  )
  // Nada se ha borrado todavía: el aviso va antes.
  expect((await entries()).map((entry) => entry.cidr)).toContain(cidr)
  await page.getByTestId('ip-remove-form').getByRole('button', { name: 'Cancelar' }).click()
  await expect(page.getByTestId('ip-remove-form')).toBeHidden()

  // Sesión nueva: la baja también es sensible.
  await signOut(page)
  await signIn(page, who)
  await page.goto('/lista-blanca')
  await page.getByTestId(`ip-remove-${cidr}`).click()
  await page.getByTestId('ip-remove-form').getByRole('button', { name: 'Retirar' }).click()
  await confirmIdentity(page, who)
  await expect(page.getByTestId('ip-notice')).toHaveText('Entrada retirada.')
  expect((await entries()).map((entry) => entry.cidr)).not.toContain(cidr)
})
