/* eslint-disable @typescript-eslint/no-explicit-any -- cuerpos JSON de la API real, sin tipar a propósito: el test comprueba el contrato, no lo importa. */
import { execFileSync } from 'node:child_process'
import { expect, test } from '@playwright/test'
import { resolveContainerRuntime } from '../scripts/container-runtime'
import { mailLogMark, mailsSince, waitForMailLink, waitForMails } from './fixtures/mailLog'
import { RealSession, skipUnlessLocalTarget } from './fixtures/realSession'

/**
 * `docs/modulos/REQ-COM/funcional.md §12.7` (`1.19a-1`, `REQ-CORE-007`), `E2E-19a1-1` a `-4`: el motor de avisos contra la API
 * real, por HTTP con cookie de sesión y CSRF, con el `worker` real (mailer `log`). Sin navegador: las pantallas son de `1.19a-2`.
 *
 * `1.19a-1` no trae ningún módulo emisor: emite `apps/api/tests/Support/e2e-real-notify.php` (tipos de prueba, solo `local` y
 * `testing`), dentro del contenedor de la API.
 *
 * Dos accesos en todo el fichero: el administrador del centro («A») y un usuario desechable («B», alta con invitación y canje).
 *
 * Solo con `E2E_REAL_API=1`: `npm run test:e2e:real` (suite `core-notificaciones`, apps/web/scripts/e2e-real-api.sh).
 */
const SLUG = process.env.E2E_TENANT_SLUG ?? 'demo'
const ADMIN_EMAIL = process.env.E2E_ADMIN_EMAIL ?? ''
const ADMIN_PASSWORD = process.env.E2E_ADMIN_PASSWORD ?? ''
const API_CONTAINER = process.env.API_CONTAINER ?? 'plataforma-api'
const BASE_DOMAIN = process.env.E2E_BASE_DOMAIN ?? 'plataforma.test'

interface Emitted {
  notifications: string[]
  discarded: number
}

function emit(email: string, type = 'prueba.aviso', key?: string): Emitted {
  const args = [
    'exec',
    '-e',
    'E2E_ALLOW_DESTRUCTIVE=1',
    API_CONTAINER,
    'php',
    'tests/Support/e2e-real-notify.php',
    SLUG,
    email,
    type,
    ...(key === undefined ? [] : [key]),
  ]
  const output = execFileSync(resolveContainerRuntime(), args, {
    encoding: 'utf8',
    timeout: 60_000,
  })

  return JSON.parse(output.trim().split('\n').pop() as string) as Emitted
}

test.describe('E2E-19a1 (REQ-CORE-007): avisos propios y correo contra la API real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real, el worker y un centro de pruebas: `npm run test:e2e:real` (apps/web/scripts/e2e-real-api.sh).',
  )
  skipUnlessLocalTarget()
  test.describe.configure({ mode: 'serial' })

  let a: RealSession
  let b: RealSession
  const bEmail = `e2e-avisos-${Date.now()}@example.com`
  const bPassword = `Cl@ve-E2E-avisos-${Date.now()}-Segura9!`

  const list = async (session: RealSession, query = ''): Promise<any[]> =>
    (await session.json('GET', `me/notifications${query}`, 200)).data

  const count = async (session: RealSession): Promise<number> =>
    (await session.json('GET', 'me/notifications/unread-count', 200)).data.count

  test.beforeAll(async () => {
    a = await RealSession.login(SLUG, ADMIN_EMAIL, ADMIN_PASSWORD)

    // El idioma de B (alemán) debe estar activo en el centro.
    await a.json('PATCH', 'tenant/settings', 200, {
      regional: { active_locales: ['es-ES', 'de'] },
    })

    const mark = await mailLogMark()
    await a.json('POST', 'users', 201, {
      email: bEmail,
      person: { given_name: 'FicticiaAvisos', family_name_1: 'Pruebas' },
      send_invitation: true,
    })
    const link = await waitForMailLink(mark, bEmail, 'activar')
    await RealSession.redeemInvitation(SLUG, link.split('/').pop() as string, bPassword)
    b = await RealSession.login(SLUG, bEmail, bPassword)
    await b.json('PATCH', 'me', 200, { person: { locale: 'de' } })
  })

  test.afterAll(async () => {
    await a?.dispose()
    await b?.dispose()
  })

  test('E2E-19a1-1: emitir, verlo en el listado y el recuento, y marcar uno y todos como leídos', async () => {
    const before = await count(b)
    const mark = await mailLogMark()
    const first = emit(bEmail).notifications[0]
    const second = emit(bEmail, 'prueba.urgente').notifications[0]
    const third = emit(bEmail).notifications[0]

    expect(await count(b)).toBe(before + 3)

    const rows = await list(b)
    expect(rows.map((n) => n.public_id).slice(0, 3)).toEqual([third, second, first])
    expect(rows[2]).toMatchObject({
      type: 'prueba.aviso',
      title: 'Testmitteilung E2E',
      body: 'Es gibt Neuigkeiten zu Lucía.',
      link: '/avisos',
      read_at: null,
    })

    const read = await b.json('POST', `me/notifications/${first}/read`, 200)
    expect(read.data.read_at).not.toBeNull()
    expect(await count(b)).toBe(before + 2)
    expect((await list(b, '?unread=true')).map((n) => n.public_id)).not.toContain(first)

    const all = await b.json('POST', 'me/notifications/read-all', 200)
    expect(all.data.updated).toBe(before + 2)
    expect(await count(b)).toBe(0)
    expect(await list(b, '?unread=true')).toEqual([])
    // Cada test espera los correos que provoca: si no, llegarían durante el siguiente.
    await waitForMails(mark, bEmail, 3)
  })

  test('E2E-19a1-2: el worker envía el correo en el idioma del destinatario, con enlace, sin adjunto y sin el alumno en el asunto', async () => {
    const mark = await mailLogMark()
    emit(bEmail)

    const [mail] = await waitForMails(mark, bEmail, 1)
    const subject = /^Subject: (.*)$/m.exec(mail)?.[1].trim()

    expect(subject).toBe('Testmitteilung E2E')
    expect(subject).not.toContain('Lucía')
    expect(mail).toContain('Es gibt Neuigkeiten zu Lucía.')
    expect(mail).toContain(`https://${SLUG}.${BASE_DOMAIN}/avisos`)
    expect(mail).toContain('Content-Type: text/plain')
    expect(mail).toContain('Content-Type: text/html')
    expect(mail).not.toMatch(/Content-Disposition: attachment/i)
  })

  test('E2E-19a1-3: A no puede marcar un aviso de B (404) y B lo conserva sin leer', async () => {
    const mark = await mailLogMark()
    const theirs = emit(bEmail).notifications[0]

    const foreign = await a.send('POST', `me/notifications/${theirs}/read`)
    const missing = await a.send('POST', 'me/notifications/01HZZZZZZZZZZZZZZZZZZZZZZZ/read')

    expect(foreign.status()).toBe(404)
    expect(missing.status()).toBe(404)
    expect((await foreign.json()).type).toBe((await missing.json()).type)
    expect((await list(a)).map((n) => n.public_id)).not.toContain(theirs)
    expect((await a.json('POST', 'me/notifications/read-all', 200)).data.updated).toBe(0)

    const mine = (await list(b)).find((n) => n.public_id === theirs)
    expect(mine?.read_at).toBeNull()
    await waitForMails(mark, bEmail, 1)
  })

  test('E2E-19a1-4: dos emisiones con la misma clave de idempotencia son un solo aviso y un solo correo', async () => {
    const before = (await list(b)).length
    const mark = await mailLogMark()
    const key = `e2e-19a1-4-${Date.now()}`

    const first = emit(bEmail, 'prueba.aviso', key)
    const second = emit(bEmail, 'prueba.aviso', key)

    expect(second.notifications).toEqual(first.notifications)
    expect((await list(b)).length).toBe(before + 1)

    // Centinela: el `worker` procesa la cola en orden, así que cuando llega su correo ya habría salido el duplicado.
    emit(bEmail, 'prueba.aviso', `${key}-centinela`)
    await waitForMails(mark, bEmail, 2)
    await new Promise((resolve) => setTimeout(resolve, 2000))

    expect(await mailsSince(mark, bEmail)).toHaveLength(2)
  })
})
