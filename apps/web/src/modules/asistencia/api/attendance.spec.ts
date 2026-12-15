/**
 * `REQ-ACAD-003` (`1.13-a2` T3, `asistencia.md §6.1`): rutas, métodos y cabeceras del cliente del pase de lista. El id de ruta
 * se codifica; las lecturas con nombres de menores van sin caché del navegador; el alta lleva `Idempotency-Key`.
 */
import { beforeEach, describe, expect, it, vi } from 'vitest'

const apiFetch = vi.fn()

vi.mock('@/api/client', () => ({ apiFetch: (...args: unknown[]) => apiFetch(...args) }))

const api = await import('./index')

const HOSTILE = '01ABC/../x?y=1#z'

beforeEach(() => {
  apiFetch.mockReset().mockResolvedValue({})
})

function last(): [string, RequestInit | undefined] {
  return apiFetch.mock.calls.at(-1) as [string, RequestInit | undefined]
}

describe('CA-ACAD-177 (REQ-ACAD-003): cliente de asistencia', () => {
  it('la hoja del día pide fecha y grupo en la query, sin caché', async () => {
    await api.getDaySheet({ date: '2026-10-05', group: 'G1' })

    expect(last()[0]).toBe('/attendance/day-sheet?date=2026-10-05&group=G1')
    expect(last()[1]).toMatchObject({ cache: 'no-store' })

    await api.getDaySheet()

    expect(last()[0]).toBe('/attendance/day-sheet')
  })

  it('el detalle codifica el id y va sin caché', async () => {
    await api.getAttendanceRoll(HOSTILE)

    expect(last()[0]).toBe(`/attendance-rolls/${encodeURIComponent(HOSTILE)}`)
    expect(last()[1]).toMatchObject({ cache: 'no-store' })
  })

  it('el alta es POST con Idempotency-Key y cuerpo JSON', async () => {
    const body = { group: 'G1', date: '2026-10-05', timetable_session: null, marks: [] }

    await api.createAttendanceRoll(body, 'KEY1')

    expect(last()[0]).toBe('/attendance-rolls')
    expect(last()[1]).toMatchObject({ method: 'POST', headers: { 'Idempotency-Key': 'KEY1' } })
    expect(JSON.parse(String(last()[1]?.body))).toEqual(body)
  })

  it('la corrección es PUT con version y el conjunto completo de marcas', async () => {
    await api.updateAttendanceRoll('R1', {
      version: 2,
      marks: [{ enrollment: 'E1', type: 'falta' }],
    })

    expect(last()[0]).toBe('/attendance-rolls/R1')
    expect(last()[1]).toMatchObject({ method: 'PUT' })
    expect(JSON.parse(String(last()[1]?.body))).toEqual({
      version: 2,
      marks: [{ enrollment: 'E1', type: 'falta' }],
    })
  })
})
