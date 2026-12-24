/**
 * `REQ-BO-007`, `CA-BOUI-046`: el registro de acciones pagina por cursor, filtra por acción, rango, actor y centro (por
 * identificador público) y no ofrece exportación. Las entradas las generan cambios sintéticos del interruptor de un *flag*.
 */
import { account, api, expect, signIn, test } from './support/fixtures'

// Flag propio: queda apagado al terminar y `bo-flags` comprueba el estado de los otros dos.
const FLAG = 'e2e.bo_gamma'
// La API devuelve 50 por tanda: hay que generar más para que exista una segunda.
const ROWS = 55

test('CA-BOUI-046 (REQ-BO-007): cursor, filtros por acción y rango, y sin exportación', async ({
  page,
}) => {
  test.setTimeout(240_000)

  const who = account('superadmin')

  await signIn(page, who)

  for (let index = 0; index < ROWS; index += 1) {
    const reply = await api(page, 'PUT', `/feature-flags/${FLAG}/state`, {
      status: 'forced_off',
      reason: `Entrada sintética ${index}`,
    })

    expect(reply.status).toBe(200)
  }

  // #1029: el año 0 no llega al motor.
  expect((await api(page, 'GET', '/admin-action-logs?occurred_at_from=0000-01-01')).status).toBe(422)

  const me = (await api(page, 'GET', '/me')).body as { public_id: string }
  const requests: URL[] = []

  page.on('request', (request) => {
    if (request.url().includes('/api/platform/v1/admin-action-logs')) {
      requests.push(new URL(request.url()))
    }
  })

  await page.getByRole('navigation').getByRole('link', { name: 'Registro de acciones' }).click()
  await expect(page.getByRole('heading', { level: 1, name: 'Registro de acciones' })).toBeVisible()
  await expect(page.getByRole('button', { name: /Exportar/ })).toHaveCount(0)

  // Filtro por acción desde la barra de filtros.
  await page.getByRole('button', { name: /^Acción( \(\d+\))?$/ }).click()
  await page.getByRole('menuitemcheckbox', { name: 'Estado de un flag cambiado' }).click()
  await page.keyboard.press('Escape')
  await expect(page).toHaveURL(/action=flag\.estado_cambiado/)

  const today = new Date().toISOString().slice(0, 10)
  await page.goto(
    `/registro?action=flag.estado_cambiado&occurred_at_from=${today}&occurred_at_to=${today}&actor_platform_admin_id=${me.public_id}`,
  )

  const rows = page.locator('tbody tr')
  await expect(rows.first()).toContainText('Estado de un flag cambiado')
  await expect(rows.first()).toContainText('Usted')
  const firstPage = await rows.count()
  expect(firstPage).toBe(50)

  await page.getByRole('button', { name: 'Cargar más' }).click()
  await expect.poll(() => rows.count()).toBeGreaterThan(firstPage)
  await expect(rows.first()).toContainText('Estado de un flag cambiado')

  const next = requests.at(-1)!
  expect(next.searchParams.get('cursor')).toBeTruthy()
  expect(next.searchParams.has('page')).toBe(false)
  expect(next.searchParams.get('occurred_at_to')).toBe(today)
  expect(next.searchParams.get('actor_platform_admin_id')).toBe(me.public_id)

  // Un periodo anterior a la plataforma no tiene nada: el rango se aplica en el servidor.
  await page.goto('/registro?occurred_at_from=2000-01-01&occurred_at_to=2000-01-02')
  await expect(page.getByText('Ningún resultado con estos filtros.')).toBeVisible()
})
