/**
 * `REQ-ACAD-003` (`1.13-b` T3, `asistencia.md §6.1` endpoints 7 a 14): rutas, métodos, cuerpos y cabeceras del cliente de informes,
 * justificación, ajustes y alertas. Las lecturas con nombres de menores van sin caché; la justificación lleva `Idempotency-Key`;
 * el id de ruta se codifica.
 */
import { beforeEach, describe, expect, it, vi } from 'vitest'

const apiFetch = vi.fn()

vi.mock('@/api/client', () => ({ apiFetch: (...args: unknown[]) => apiFetch(...args) }))

const api = await import('./index')

beforeEach(() => {
  apiFetch.mockReset().mockResolvedValue({})
})

function last(): [string, RequestInit | undefined] {
  return apiFetch.mock.calls.at(-1) as [string, RequestInit | undefined]
}

describe('CA-ACAD-190 (REQ-ACAD-003): cliente de informes y alertas', () => {
  it('marcas de una matrícula: query sin vacíos y sin caché', async () => {
    await api.listMarks({ enrollment: 'E1', from: '2026-10-01', to: '', page: 2, per_page: 25 })

    expect(last()[0]).toBe('/attendance-marks?enrollment=E1&from=2026-10-01&page=2&per_page=25')
    expect(last()[1]).toMatchObject({ cache: 'no-store' })
  })

  it('resumen del grupo: group, from y to, sin caché', async () => {
    await api.getSummary({ group: 'G1', from: '2026-10-01', to: '2026-10-31' })

    expect(last()[0]).toBe('/attendance-summary?group=G1&from=2026-10-01&to=2026-10-31')
    expect(last()[1]).toMatchObject({ cache: 'no-store' })
  })

  it('justificar es POST con Idempotency-Key y el cuerpo exacto', async () => {
    await api.createJustification({ enrollment: 'E1', from: '2026-10-01', to: '2026-10-02' }, 'KEY')

    expect(last()[0]).toBe('/attendance-justifications')
    expect(last()[1]).toMatchObject({ method: 'POST', headers: { 'Idempotency-Key': 'KEY' } })
    expect(JSON.parse(String(last()[1]?.body))).toEqual({
      enrollment: 'E1',
      from: '2026-10-01',
      to: '2026-10-02',
    })
  })

  it('retirar la justificación es DELETE con el id codificado', async () => {
    await api.retractJustification('01ABC/../x?y=1#z')

    expect(last()[0]).toBe('/attendance-marks/01ABC%2F..%2Fx%3Fy%3D1%23z/justification')
    expect(last()[1]).toMatchObject({ method: 'DELETE' })
  })

  it('ajustes: GET sin caché y PUT con el umbral o null', async () => {
    await api.getSettings()
    expect(last()[0]).toBe('/attendance-settings')
    expect(last()[1]).toMatchObject({ cache: 'no-store' })

    await api.putSettings(5)
    expect(last()[1]).toMatchObject({ method: 'PUT' })
    expect(JSON.parse(String(last()[1]?.body))).toEqual({ unjustified_absence_threshold: 5 })

    await api.putSettings(null)
    expect(JSON.parse(String(last()[1]?.body))).toEqual({ unjustified_absence_threshold: null })
  })

  it('alertas: listado con curso y estado, y PATCH atendida con el id codificado', async () => {
    await api.listAlerts({ academic_year: 'Y1', status: 'abierta', page: 1, per_page: 25 })
    expect(last()[0]).toBe('/attendance-alerts?academic_year=Y1&status=abierta&page=1&per_page=25')

    await api.attendAlert('A/1')
    expect(last()[0]).toBe('/attendance-alerts/A%2F1')
    expect(last()[1]).toMatchObject({ method: 'PATCH' })
    expect(JSON.parse(String(last()[1]?.body))).toEqual({ status: 'atendida' })
  })
})
