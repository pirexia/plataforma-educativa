// REQ-BO-007: registro de acciones de plataforma (P-62; CA-BOUI-046).
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

import de from '@/i18n/locales/de.json'
import en from '@/i18n/locales/en.json'
import es from '@/i18n/locales/es.json'
import fr from '@/i18n/locales/fr.json'
import { fakeApi, meBody, mountApp, resetApp } from '@/testing/harness'
import { ADMIN_ACTIONS } from './catalog'

resetApp()

const ALL = ['auditoria_plataforma.leer', 'admin.leer', 'tenant.leer']

const log = (extra: Record<string, unknown> = {}) => ({
  public_id: '01LOG',
  occurred_at: '2026-12-22T10:00:00Z',
  actor_type: 'platform_admin',
  actor_platform_admin_public_id: '01ADMINADMINADMINADMINADMI',
  affected_tenant_public_id: '01TENANTTENANTTENANTTENANT',
  subject_public_id: '01SUBJECT',
  action: 'flag.reglas_cambiadas',
  reason: 'Motivo sintético',
  ...extra,
})

const api = (capabilities = ALL) =>
  fakeApi({
    'GET /me': [200, meBody({ capabilities, public_id: '01ADMINADMINADMINADMINADMI' })],
    'GET /admin-action-logs': (call) => [
      200,
      {
        data: [
          log(call.path.includes('cursor=') ? { public_id: '02LOG', action: 'admin.creado' } : {}),
        ],
        meta: call.path.includes('cursor=')
          ? { next_cursor: null, has_more: false }
          : { next_cursor: 'siguiente', has_more: true },
      },
    ],
    'GET /admins/01ADMINADMINADMINADMINADMI': [
      200,
      { public_id: '01ADMINADMINADMINADMINADMI', name: 'A', email: 'a@example.com' },
    ],
    'GET /tenants/01TENANTTENANTTENANTTENANT': [
      200,
      { public_id: '01TENANTTENANTTENANTTENANT', name: 'Centro Ficticio' },
    ],
  })

describe('registro de acciones (REQ-BO-007)', () => {
  it('CA-BOUI-046: pagina por cursor y no ofrece exportación ni página', async () => {
    const fake = api()
    const { body } = await mountApp('/registro')

    expect(body.text()).toContain('Reglas de un flag cambiadas')
    expect(body.text()).not.toContain('Exportar')
    expect(body.text()).not.toContain('Página siguiente')

    await body
      .findAll('button')
      .find((button) => button.text() === 'Cargar más')!
      .trigger('click')
    await new Promise((done) => setTimeout(done))

    const calls = fake.of('GET /admin-action-logs')
    expect(calls[1]!.path).toContain('cursor=siguiente')
    expect(calls[1]!.path).not.toContain('page=')
    expect(body.text()).toContain('Administrador creado')
  })

  it('CA-BOUI-046: filtra por acción y rango, con el día final completo', async () => {
    const fake = api()

    await mountApp(
      '/registro?action=admin.creado&occurred_at_from=2026-12-01&occurred_at_to=2026-12-22&actor_platform_admin_id=01ADMINADMINADMINADMINADMI&affected_tenant_id=01TENANTTENANTTENANTTENANT',
    )

    const query = new URL(`http://x${fake.of('GET /admin-action-logs')[0]!.path}`).searchParams
    expect(query.get('action')).toBe('admin.creado')
    expect(query.get('occurred_at_from')).toBe('2026-12-01')
    expect(query.get('occurred_at_to')).toBe('2026-12-22T23:59:59')
    expect(query.get('actor_platform_admin_id')).toBe('01ADMINADMINADMINADMINADMI')
    expect(query.get('affected_tenant_id')).toBe('01TENANTTENANTTENANTTENANT')
  })

  it('sin la capacidad de buscar, no declara los filtros de actor ni de centro', async () => {
    const fake = api(['auditoria_plataforma.leer'])

    await mountApp(
      '/registro?actor_platform_admin_id=01ADMINADMINADMINADMINADMI&affected_tenant_id=01TENANTTENANTTENANTTENANT',
    )

    expect(fake.of('GET /admin-action-logs')[0]!.path).not.toMatch(/actor_platform|affected_tenant/)
  })

  it('el catálogo de acciones es el de la API y está traducido en los cuatro idiomas', () => {
    const source = readFileSync(
      resolve(process.cwd(), '../api/app/Modules/Backoffice/Domain/AdminActionLogAction.php'),
      'utf-8',
    )

    expect(ADMIN_ACTIONS).toEqual([...source.matchAll(/case \w+ = '([^']+)';/g)].map((m) => m[1]))

    for (const messages of [es, en, de, fr]) {
      for (const action of ADMIN_ACTIONS) {
        const value = action
          .split('.')
          .reduce<unknown>(
            (node, key) => (node as Record<string, unknown> | undefined)?.[key],
            messages.adminActions,
          )

        expect(typeof value, action).toBe('string')
      }
    }
  })
})
