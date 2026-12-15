/**
 * `asistencia.md §9.1`, `AR-11` (`REQ-ACAD-003`, `1.13-a2` T3): rutas SPA de `asistencia` con su permiso exacto (nunca `[]`),
 * entrada de menú y registro del módulo. Informes, alertas y ajustes son de `1.13-b`: aquí no existen.
 */
import { describe, expect, it } from 'vitest'
import router from '@/router'
import { moduleShells } from '@/navigation/modules'
import { shell } from './shell'

function routeOf(name: string) {
  const route = router.getRoutes().find((candidate) => candidate.name === name)

  expect(route, `no existe la ruta ${name}`).toBeDefined()

  return route!
}

describe('REQ-ACAD-003 (§9.1): rutas SPA de asistencia', () => {
  it.each([
    ['attendance-day', '/asistencia'],
    ['attendance-roll', '/asistencia/pase'],
  ])('%s es %s, layout app y exige exactamente asistencia.leer', (name, path) => {
    const route = routeOf(name)

    expect(route.path).toBe(path)
    expect(route.meta.layout).toBe('app')
    expect(route.meta.permissions).toEqual(['asistencia.leer'])
    expect(route.meta.academicYearScoped).toBeUndefined()
  })

  it('el pase cuelga de la hoja del día y solo la hoja tiene entrada de menú', () => {
    expect(routeOf('attendance-roll').meta.breadcrumbParent).toBe('attendance-day')
    expect(shell.navigation.map((entry) => [entry.route, entry.labelKey])).toEqual([
      ['attendance-day', 'asistencia.nav.day'],
    ])
    expect(shell.dashboardBlocks).toEqual([])
  })

  it('ninguna ruta de asistencia usa permissions []', () => {
    const empty = router
      .getRoutes()
      .filter((route) => String(route.name ?? '').startsWith('attendance'))
      .filter((route) => route.meta.permissions?.length === 0)

    expect(empty).toEqual([])
  })

  it('está registrado en el registro de módulos', () => {
    expect(moduleShells).toContain(shell)
  })
})
