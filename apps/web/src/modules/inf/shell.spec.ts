/** `CA-INF-080` (`REQ-INF-001`, `1.18-e1a`): registro del módulo (`AR-11`), ruta y menú según permiso (`ADR-053 §3`). */
import { describe, expect, it } from 'vitest'
import router from '@/router'
import { moduleShells } from '@/navigation/modules'
import { visibleNavigationEntries } from '@/navigation/registry'
import { shell } from './shell'

const ids = (permissions: string[]) =>
  visibleNavigationEntries(router, permissions)
    .map((entry) => entry.id)
    .filter((id) => id.startsWith('inf.'))

describe('registro de inf (AR-11, ADR-053)', () => {
  it('está registrado y su ruta exige ciclo_infantil.leer', () => {
    expect(moduleShells).toContain(shell)

    const route = router.getRoutes().find((candidate) => candidate.name === 'infant-cycle')!

    expect(route.path).toBe('/infantil/ciclo')
    expect(route.meta.permissions).toEqual(['ciclo_infantil.leer'])
    expect(route.meta.academicYearScoped).toBe(true)
  })

  it('las rutas de agenda y adaptación exigen su permiso de lectura (1.18-e1b)', () => {
    const permissionsOf = (name: string) =>
      router.getRoutes().find((candidate) => candidate.name === name)!.meta.permissions

    expect(permissionsOf('infant-daily')).toEqual(['agenda_infantil.leer'])
    expect(permissionsOf('infant-daily-log')).toEqual(['agenda_infantil.leer'])
    expect(permissionsOf('infant-adaptation')).toEqual(['adaptacion_infantil.leer'])
  })

  it('indicadores exige escribir, para no enseñarlos a las familias (1.18-e2a)', () => {
    const permissionsOf = (name: string) =>
      router.getRoutes().find((candidate) => candidate.name === name)!.meta.permissions

    expect(permissionsOf('infant-indicators')).toEqual(['informe_desarrollo.actualizar'])
    expect(permissionsOf('infant-reports')).toEqual(['informe_desarrollo.leer'])
    expect(permissionsOf('infant-report')).toEqual(['informe_desarrollo.leer'])
    expect(ids(['informe_desarrollo.leer'])).toEqual(['inf.reports'])
  })

  it('CA-INF-080: sin permisos de inf no hay entrada; con la lectura del ciclo, sí', () => {
    expect(ids(['alumno.leer'])).toEqual([])
    expect(ids(['agenda_infantil.leer', 'adaptacion_infantil.leer']).sort()).toEqual([
      'inf.adaptation',
      'inf.daily',
    ])
    expect(ids(['ciclo_infantil.leer'])).toEqual(['inf.cycle'])
  })
})
