/**
 * `asistencia.md §9.1`, `AR-11` (`REQ-ACAD-003`, `1.13-a2` T3): rutas SPA de `asistencia` con su permiso exacto (nunca `[]`),
 * entrada de menú y registro del módulo; `1.13-b` T3 añade informes, ficha del alumno, alertas y ajustes (`CA-ACAD-190`).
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
    ['attendance-group-report', '/asistencia/informes'],
    ['attendance-student', '/asistencia/alumno/:enrollment'],
    ['attendance-alerts', '/asistencia/alertas'],
  ])('%s es %s, layout app y exige exactamente asistencia.leer', (name, path) => {
    const route = routeOf(name)

    expect(route.path).toBe(path)
    expect(route.meta.layout).toBe('app')
    expect(route.meta.permissions).toEqual(['asistencia.leer'])
  })

  it('informes y alertas muestran el selector de curso; la hoja del día, el pase y la ficha no', () => {
    expect(routeOf('attendance-group-report').meta.academicYearScoped).toBe(true)
    expect(routeOf('attendance-alerts').meta.academicYearScoped).toBe(true)
    expect(routeOf('attendance-day').meta.academicYearScoped).toBeUndefined()
    expect(routeOf('attendance-roll').meta.academicYearScoped).toBeUndefined()
    expect(routeOf('attendance-student').meta.academicYearScoped).toBeUndefined()
  })

  it('ajustes exige configuracion_asistencia.leer y está en administracion', () => {
    const route = routeOf('attendance-settings')

    expect(route.path).toBe('/asistencia/ajustes')
    expect(route.meta.permissions).toEqual(['configuracion_asistencia.leer'])
    expect(shell.navigation.find((entry) => entry.route === 'attendance-settings')?.section).toBe(
      'administracion',
    )
  })

  it('el pase y la ficha cuelgan de su pantalla y no tienen menú; hoja, informes, alertas y ajustes sí', () => {
    expect(routeOf('attendance-roll').meta.breadcrumbParent).toBe('attendance-day')
    expect(routeOf('attendance-student').meta.breadcrumbParent).toBe('attendance-group-report')
    expect(shell.navigation.map((entry) => [entry.route, entry.labelKey])).toEqual([
      ['attendance-day', 'asistencia.nav.day'],
      ['attendance-group-report', 'asistencia.nav.report'],
      ['attendance-alerts', 'asistencia.nav.alerts'],
      ['attendance-settings', 'asistencia.nav.settings'],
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
