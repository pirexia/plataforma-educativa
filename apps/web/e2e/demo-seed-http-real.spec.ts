/* eslint-disable @typescript-eslint/no-explicit-any -- cuerpos JSON de la API real, sin tipar a propósito: el test comprueba el contrato, no lo importa. */
import { test, expect } from '@playwright/test'
import { RealSession, skipUnlessLocalTarget } from './fixtures/realSession'

/**
 * `REQ-SEED` (1.15b-a, `docs/modulos/REQ-SEED/funcional.md §16.5`): datos de `demo:seed` por HTTP real (cookie de sesión y CSRF).
 * Cubre `CA-SEED-004` (rechazo con un centro sin marca; lo ejecuta el guion y aquí se asevera), `RN-SEED-01`/`-02` (`--env=local` no
 * salta la guarda), acceso con cuentas generadas en dos centros (`CA-SEED-010`, `-018`), `CA-SEED-013` (módulo no contratado) y
 * `CA-SEED-031` (petición cruzada de usuarios entre centros).
 *
 * Solo con `E2E_REAL_API=1`: `npm run test:e2e:real:demo` (apps/web/scripts/e2e-real-demo.sh), que genera los centros.
 */
test.describe('CA-SEED-004, -013, -031 (REQ-SEED): centros de demostración por HTTP real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y los centros generados: ejecútalo con `npm run test:e2e:real:demo` (apps/web/scripts/e2e-real-demo.sh).',
  )
  skipUnlessLocalTarget()

  const env = (name: string): string => process.env[name] ?? ''

  const CONCERTADO = 'demo-concertado'
  const PUBLICO = 'demo-publico'
  const DOMAIN = '@example.com'

  const sessions: RealSession[] = []
  let adminA: RealSession
  let adminB: RealSession
  let conserjeA: RealSession
  let conserjeB: RealSession

  const login = async (slug: string, account: string): Promise<RealSession> => {
    const session = await RealSession.login(
      slug,
      `${account}.${slug}${DOMAIN}`,
      env('DEMO_SEED_PASSWORD'),
    )
    sessions.push(session)

    return session
  }

  test.beforeAll(async () => {
    test.setTimeout(180_000)

    if (env('E2E_REAL_API') !== '1') {
      return
    }

    adminA = await login(CONCERTADO, 'admin')
    adminB = await login(PUBLICO, 'admin')
    conserjeA = await login(CONCERTADO, 'conserjeria1')
    conserjeB = await login(PUBLICO, 'conserjeria1')
  })

  test.afterAll(async () => {
    for (const session of sessions) {
      await session.dispose()
    }
  })

  const users = async (session: RealSession): Promise<{ total: number; data: any[] }> => {
    const body = await session.json('GET', 'users?per_page=100&sort=email', 200)

    return { total: body.meta.total, data: body.data }
  }

  test('CA-SEED-004: con un centro sin marca, demo:seed sale con 2 y no crea ningún centro', () => {
    expect(env('E2E_DEMO_GUARD_EXIT')).toBe('2')
    expect(env('E2E_DEMO_GUARD_CREATED')).toBe('0')
  })

  test('RN-SEED-01/-02: `--env=local` no salta la guarda de un despliegue en production', () => {
    expect(env('E2E_DEMO_ENV_EXIT')).toBe('2')
    expect(env('E2E_DEMO_ENV_CREATED')).toBe('0')
  })

  test('CA-SEED-010: las cuentas generadas entran en dos centros y ven su propio centro', async () => {
    const teacher = await login(PUBLICO, 'docente1')
    const me = await teacher.json('GET', 'me', 200)
    expect(JSON.stringify(me)).toContain(`docente1.${PUBLICO}${DOMAIN}`)

    for (const [session, slug] of [
      [adminA, CONCERTADO],
      [adminB, PUBLICO],
    ] as const) {
      const { total, data } = await users(session)
      expect(total).toBeGreaterThan(16)
      expect(data.every((u) => u.email.endsWith(`.${slug}${DOMAIN}`))).toBe(true)
    }

    // `CA-SEED-018`: los cuatro idiomas preferidos entre las cuentas.
    for (const locale of ['es-ES', 'en', 'de', 'fr']) {
      const body = await adminA.json('GET', `users?locale=${locale}&per_page=1`, 200)
      expect(body.meta.total, locale).toBeGreaterThan(0)
    }
  })

  test('CA-SEED-013: el módulo no contratado responde 403 module-disabled y el contratado funciona', async () => {
    const contracted = await conserjeA.send('GET', 'door/students?q=ana')
    expect(contracted.status(), await contracted.text()).toBeLessThan(300)

    const disabled = await conserjeB.send('GET', 'door/students?q=ana')
    expect(disabled.status()).toBe(403)
    expect(((await disabled.json()) as any).type).toBe('urn:pge:error:module-disabled')
  })

  test('CA-SEED-031: un usuario de un centro no existe para otro, ni en el detalle ni en el listado', async () => {
    const other = (await users(adminB)).data[0]
    const own = (await users(adminA)).data[0]

    expect((await adminB.send('GET', `users/${other.public_id}`)).status()).toBe(200)
    expect((await adminA.send('GET', `users/${other.public_id}`)).status()).toBe(404)
    expect((await adminB.send('GET', `users/${own.public_id}`)).status()).toBe(404)

    const search = await adminA.json('GET', `users?q=${encodeURIComponent(other.email)}`, 200)
    expect(search.meta.total).toBe(0)
  })
})
