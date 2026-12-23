/**
 * `REQ-BO-007` (issue #984, `datos.md §2.7`): retirar un rol cierra en el acto las sesiones del administrador y deja
 * `sesion.cerrada`. Los roles originales se reponen para el resto de tests.
 */
import { account, api, expect, signIn, test } from './support/fixtures'
import { nextCode } from './support/totp'

test('#984 (REQ-BO-007): retirar un rol expulsa la sesión abierta y queda auditado', async ({
  page,
  browser,
}) => {
  test.setTimeout(240_000)

  const actor = account('superadmin')
  const target = account('soporte')

  const other = await browser.newContext()
  const targetPage = await other.newPage()

  await signIn(targetPage, target)
  await signIn(page, actor)

  const reauth = await api(page, 'POST', '/auth/reauthenticate', {
    password: actor.password,
    code: await nextCode(actor.totp_secret!),
  })
  expect(reauth.status).toBeLessThan(300)

  const admins = (await api(page, 'GET', '/admins?per_page=100')).body as {
    data: { public_id: string; email: string; roles: string[] }[]
  }
  const found = admins.data.find((admin) => admin.email === target.email)!
  const rolesPath = `/admins/${found.public_id}/roles`

  try {
    expect((await api(targetPage, 'GET', '/me')).status).toBe(200)

    const removed = await api(page, 'PUT', rolesPath, {
      roles: ['comercial'],
      reason: 'Retirada sintética de E2E',
    })
    expect(removed.status).toBeLessThan(300)

    expect((await api(targetPage, 'GET', '/me')).status).toBe(401)

    const log = (await api(page, 'GET', '/admin-action-logs?action=sesion.cerrada')).body as {
      data: { subject_public_id: string; context: { end_reason?: string } | null }[]
    }
    expect(
      log.data
        .filter((entry) => entry.context?.end_reason === 'revocada_admin')
        .map((entry) => entry.subject_public_id),
    ).toContain(found.public_id)
  } finally {
    await api(page, 'PUT', rolesPath, { roles: found.roles, reason: 'Reposición de E2E' })
    await other.close()
  }
})
