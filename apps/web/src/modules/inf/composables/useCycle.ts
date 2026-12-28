/**
 * Estado de la configuración del primer ciclo del curso elegido (`funcional.md §13.6.2` punto 9). Los catálogos de `acad` (etapas,
 * grupos, escalas) solo se piden con su permiso (`RN-CORE-62`); sin él, la pantalla lo explica y sigue mostrando lo configurado.
 */
import { computed, ref, shallowRef } from 'vue'
import { listEducationLevels, listGradingScales, listGroups, listCourses } from '@/modules/acad/api'
import type { Course, EducationLevel, GradingScale, Group } from '@/modules/acad/types'
import { resolveErrorState, type ShellErrorState } from '@/layouts/errorState'
import { getRatioStatus, listCycleLevels, listInfantGroups, listRatioRules } from '../api'
import type { CycleLevel, InfantGroup, RatioRule, RatioStatusRow } from '../types'
import { allPages } from './allPages'
import { usePermissions } from './usePermissions'

export function useCycle() {
  const { can } = usePermissions()
  const canStructure = computed(() => can('estructura_academica.leer'))
  const canScales = computed(() => can('configuracion_academica.leer'))

  const levels = shallowRef<CycleLevel[]>([])
  const infantGroups = shallowRef<InfantGroup[]>([])
  const rules = shallowRef<RatioRule[]>([])
  const status = shallowRef<RatioStatusRow[]>([])
  /** Etapas de Infantil de régimen privado del curso (`RN-INF-01`). */
  const stages = shallowRef<EducationLevel[]>([])
  const courses = shallowRef<Course[]>([])
  const groups = shallowRef<Group[]>([])
  const scales = shallowRef<GradingScale[]>([])

  const loading = ref(true)
  const error = ref<ShellErrorState | null>(null)
  /** Cambia en cada recarga: las tablas locales vuelven a pintar. */
  const version = ref(0)
  let sequence = 0

  async function load(year: string): Promise<void> {
    const current = ++sequence

    loading.value = true
    error.value = null
    // `CA-INF-139`: nada del curso anterior queda en pantalla.
    levels.value = []
    infantGroups.value = []
    rules.value = []
    status.value = []
    stages.value = []
    courses.value = []
    groups.value = []
    scales.value = []

    try {
      const base = { academic_year: year, per_page: 100 }
      const [nextLevels, nextGroups, nextRules, nextStatus, nextStages, nextCourses, nextAll] =
        await Promise.all([
          listCycleLevels(year),
          listInfantGroups(year),
          listRatioRules(year),
          getRatioStatus(year),
          canStructure.value
            ? allPages((page) =>
                listEducationLevels({ ...base, page, stage: ['infantil'], regime: ['privado'] }),
              )
            : [],
          canStructure.value ? allPages((page) => listCourses({ ...base, page })) : [],
          canStructure.value ? allPages((page) => listGroups({ ...base, page })) : [],
        ])
      const nextScales = canScales.value
        ? await allPages((page) =>
            listGradingScales({ ...base, page, scale_type: ['cualitativa'] }),
          )
        : []

      if (current !== sequence) return

      levels.value = nextLevels.data
      infantGroups.value = nextGroups.data
      rules.value = nextRules.data
      status.value = nextStatus.data
      stages.value = nextStages
      courses.value = nextCourses
      groups.value = nextAll
      scales.value = nextScales
      version.value += 1
    } catch (err) {
      if (current === sequence) error.value = resolveErrorState(err) ?? { kind: 'unexpected' }
    } finally {
      if (current === sequence) loading.value = false
    }
  }

  /** Tras escribir: se releen configuración y estado sin vaciar la pantalla ni mostrar «cargando». */
  async function refresh(year: string): Promise<void> {
    const current = sequence
    const [nextLevels, nextGroups, nextRules, nextStatus] = await Promise.all([
      listCycleLevels(year),
      listInfantGroups(year),
      listRatioRules(year),
      getRatioStatus(year),
    ])

    if (current !== sequence) return

    levels.value = nextLevels.data
    infantGroups.value = nextGroups.data
    rules.value = nextRules.data
    status.value = nextStatus.data
    version.value += 1
  }

  return {
    canStructure,
    canScales,
    levels,
    infantGroups,
    rules,
    status,
    stages,
    courses,
    groups,
    scales,
    loading,
    error,
    version,
    load,
    refresh,
  }
}

export type CycleState = ReturnType<typeof useCycle>
