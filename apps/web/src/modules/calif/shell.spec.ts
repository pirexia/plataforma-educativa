/**
 * `interfaz-1.16-d.md §1` (`REQ-CALIF-001`, `1.16-d1`), `CA-CALIF-080`: registro del módulo (`AR-11`), rutas por permiso
 * y entradas de menú (`ADR-053 §3`, `RMOD-008`).
 */
import { describe, expect, it } from 'vitest'
import router from '@/router'
import { moduleShells } from '@/navigation/modules'
import { visibleNavigationEntries } from '@/navigation/registry'
import { shell } from './shell'

describe('registro de calif (AR-11, ADR-053 §2)', () => {
  it('está registrado en la navegación', () => {
    expect(moduleShells).toContain(shell)
  })

  it.each([
    ['calif-config', '/evaluacion/configuracion', 'configuracion_evaluacion.leer'],
    ['calif-group-evaluations', '/evaluacion/grupos', 'evaluacion.leer'],
    ['calif-grading', '/evaluacion/grupos/:id', 'evaluacion.leer'],
    ['calif-academic-record', '/evaluacion/alumnos/:id', 'evaluacion.leer'],
    ['calif-competency-results', '/evaluacion/grupos/:id/competencias', 'evaluacion.leer'],
    ['calif-report-cards', '/evaluacion/boletines', 'evaluacion.leer'],
    ['calif-report-settings', '/evaluacion/boletines/ajustes', 'configuracion_evaluacion.leer'],
  ])('%s existe con su permiso y curso académico', (name, path, permission) => {
    const route = router.getRoutes().find((candidate) => candidate.name === name)!

    expect(route.path).toBe(path)
    expect(route.meta.layout).toBe('app')
    expect(route.meta.permissions).toEqual([permission])
    expect(route.meta.academicYearScoped).toBe(true)
  })

  it('CA-CALIF-080: la entrada de configuración solo aparece con su permiso', () => {
    const ids = (permissions: string[]) =>
      visibleNavigationEntries(router, permissions)
        .map((entry) => entry.id)
        .filter((id) => id.startsWith('calif.'))

    expect(ids(['evaluacion.leer'])).toEqual(['calif.evaluations'])
    expect(ids(['configuracion_evaluacion.leer'])).toEqual(['calif.config'])
    expect(ids([])).toEqual([])
  })

  it.each(['calif-grading', 'calif-academic-record', 'calif-competency-results'])(
    'CA-CALIF-173 CA-CALIF-154: %s exige `evaluacion.leer` (que un tutor legal no tiene) y no está en el menú',
    (name) => {
      const route = router.getRoutes().find((candidate) => candidate.name === name)!

      expect(route.meta.permissions).toEqual(['evaluacion.leer'])
      expect(shell.navigation.map((entry) => entry.route)).not.toContain(name)
    },
  )

  it('CA-CALIF-189: los boletines no exigen `boletin.leer` (que tiene un tutor legal) ni están en el menú', () => {
    const route = router.getRoutes().find((candidate) => candidate.name === 'calif-report-cards')!

    expect(route.meta.permissions).not.toContain('boletin.leer')
    expect(shell.navigation.map((entry) => entry.route)).not.toContain('calif-report-cards')
  })
})
