/**
 * REQ-PRL-004 / REQ-FAM-UNIT-005 (`1.14c-b`, `REQ-PRL/api.md §8.9`): rutas, métodos y cuerpos de los 6 *endpoints* de
 * salida autónoma. El identificador de ruta se codifica; las lecturas no se guardan en la caché del navegador.
 */
import { beforeEach, describe, expect, it, vi } from 'vitest'

const apiFetch = vi.fn()

vi.mock('@/api/client', () => ({
  apiFetch: (...args: unknown[]) => apiFetch(...args),
}))

const api = await import('./index')

const HOSTILE = '01ABC/../x?y=1#z'
const ENCODED = encodeURIComponent(HOSTILE)

beforeEach(() => {
  apiFetch.mockReset().mockResolvedValue({})
})

function last(): [string, RequestInit | undefined] {
  return apiFetch.mock.calls.at(-1) as [string, RequestInit | undefined]
}

describe('REQ-PRL-004 (api.md §8.9.1): autorizaciones de salida autónoma', () => {
  it('lista con filtros y sin caché del navegador', async () => {
    await api.listAutonomousExitAuthorizations({ student_person: 'P1,P2', status: 'vigente' })

    expect(last()[0]).toBe('/autonomous-exit-authorizations?student_person=P1%2CP2&status=vigente')
    expect(last()[1]).toMatchObject({ cache: 'no-store' })
  })

  it('da de alta con POST y el cuerpo tal cual', async () => {
    await api.createAutonomousExitAuthorization({
      student_person: 'P1',
      authorized_by: 'G1',
      terms_version: 'V7',
      channel: 'presencial',
    })

    expect(last()[0]).toBe('/autonomous-exit-authorizations')
    expect(last()[1]).toMatchObject({
      method: 'POST',
      body: '{"student_person":"P1","authorized_by":"G1","terms_version":"V7","channel":"presencial"}',
    })
  })

  it('retira con POST .../withdrawal, con o sin motivo, y codifica el identificador', async () => {
    await api.withdrawAutonomousExitAuthorization(HOSTILE)

    expect(last()[0]).toBe(`/autonomous-exit-authorizations/${ENCODED}/withdrawal`)
    expect(last()[1]).toMatchObject({ method: 'POST', body: '{}' })

    await api.withdrawAutonomousExitAuthorization('AE1', 'motivo')
    expect(last()[1]).toMatchObject({ body: '{"notes":"motivo"}' })
  })
})

describe('REQ-PRL-004 (api.md §8.9.2): reglas de edad mínima', () => {
  it('lee sin caché, fija con PUT y borra con DELETE', async () => {
    await api.listAutonomousExitAgeRules()
    expect(last()[0]).toBe('/autonomous-exit-age-rules')
    expect(last()[1]).toMatchObject({ cache: 'no-store' })

    await api.putAutonomousExitAgeRule('eso', 12)
    expect(last()[0]).toBe('/autonomous-exit-age-rules')
    expect(last()[1]).toMatchObject({ method: 'PUT', body: '{"stage":"eso","min_age_years":12}' })

    await api.deleteAutonomousExitAgeRule(HOSTILE)
    expect(last()[0]).toBe(`/autonomous-exit-age-rules/${ENCODED}`)
    expect(last()[1]).toMatchObject({ method: 'DELETE' })
  })
})
