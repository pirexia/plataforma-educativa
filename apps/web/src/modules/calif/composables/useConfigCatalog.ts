/**
 * Catálogos que dan nombre a lo que muestra la configuración (`interfaz-1.16-d.md §4`, «Selectores degradados»): sin
 * `estructura_academica.leer` o `configuracion_academica.leer` sus *endpoints* no se piden (`RN-CORE-62`, `CA-CALIF-083`)
 * y la pantalla muestra «Nombre no disponible» y explica qué permiso falta.
 */
import { computed, ref, shallowRef } from 'vue'
import {
  listAcademicPeriods,
  listEducationLevels,
  listGradingScales,
  listSubjects,
} from '@/modules/acad/api'
import type { AcademicPeriod, EducationLevel, GradingScale, Subject } from '@/modules/acad/types'
import { resolveErrorState, type ShellErrorState } from '@/layouts/errorState'
import { listScaleAssignments } from '../api'
import type { GradingScaleAssignment } from '../types'
import { allPages } from './allPages'
import { usePermissions } from './usePermissions'

export function useConfigCatalog() {
  const { can } = usePermissions()

  const canStructure = computed(() => can('estructura_academica.leer'))
  const canAcademic = computed(() => can('configuracion_academica.leer'))
  /** El permiso de catálogo que falta para dar de alta, o `null`. */
  const missingPermission = computed(() => {
    if (!canStructure.value) return 'estructura_academica.leer'

    return canAcademic.value ? null : 'configuracion_academica.leer'
  })

  const levels = shallowRef<EducationLevel[]>([])
  const subjects = shallowRef<Subject[]>([])
  const academicPeriods = shallowRef<AcademicPeriod[]>([])
  const scales = shallowRef<GradingScale[]>([])
  const assignments = shallowRef<GradingScaleAssignment[]>([])
  const loading = ref(true)
  const error = ref<ShellErrorState | null>(null)
  let sequence = 0

  async function load(year: string): Promise<void> {
    const current = ++sequence
    const base = { academic_year: year, per_page: 100 }

    loading.value = true
    error.value = null

    try {
      const [nextAssignments, nextLevels, nextSubjects, nextPeriods, nextScales] =
        await Promise.all([
          allPages((page) => listScaleAssignments({ ...base, page })),
          canStructure.value ? allPages((page) => listEducationLevels({ ...base, page })) : [],
          canStructure.value ? allPages((page) => listSubjects({ ...base, page })) : [],
          canAcademic.value ? allPages((page) => listAcademicPeriods({ ...base, page })) : [],
          canAcademic.value ? allPages((page) => listGradingScales({ ...base, page })) : [],
        ])

      if (current !== sequence) return

      assignments.value = nextAssignments
      levels.value = nextLevels
      subjects.value = nextSubjects
      academicPeriods.value = nextPeriods
      scales.value = nextScales
    } catch (err) {
      if (current === sequence) error.value = resolveErrorState(err) ?? { kind: 'unexpected' }
    } finally {
      if (current === sequence) loading.value = false
    }
  }

  /** Tras un cambio de escala solo cambian las asignaciones. */
  async function reloadAssignments(year: string): Promise<void> {
    assignments.value = await allPages((page) =>
      listScaleAssignments({ academic_year: year, per_page: 100, page }),
    )
  }

  return {
    canStructure,
    canAcademic,
    missingPermission,
    levels,
    subjects,
    academicPeriods,
    scales,
    assignments,
    loading,
    error,
    load,
    reloadAssignments,
  }
}
