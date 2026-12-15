/**
 * `asistencia.md §2.3` F1 y `RN-ACAD-166`: estado de una lista en pantalla. Todo el grupo **presente por defecto**; solo se
 * envían las excepciones (`falta`/`retraso`). Se calcula el contador y si hay cambios sin guardar. Módulo propio (`INV-007`).
 */
import { computed, ref } from 'vue'
import type { AttendanceMark, MarkInput, RosterEntry } from '../types'

export type MarkState = 'presente' | 'falta' | 'retraso'

export function useRollForm() {
  const roster = ref<RosterEntry[]>([])
  const states = ref<Record<string, MarkState>>({})
  const saved = ref<Record<string, MarkState>>({})

  function load(list: RosterEntry[], marks: AttendanceMark[]): void {
    const next: Record<string, MarkState> = {}

    for (const entry of list) next[entry.enrollment] = 'presente'

    for (const mark of marks) {
      if (mark.type === 'falta') next[mark.enrollment] = 'falta'
      else if (mark.type === 'retraso') next[mark.enrollment] = 'retraso'
    }

    roster.value = list
    states.value = { ...next }
    saved.value = { ...next }
  }

  function set(enrollment: string, state: MarkState): void {
    states.value = { ...states.value, [enrollment]: state }
  }

  const absences = computed(() => Object.values(states.value).filter((s) => s === 'falta').length)
  const lates = computed(() => Object.values(states.value).filter((s) => s === 'retraso').length)
  const dirty = computed(() =>
    roster.value.some((e) => states.value[e.enrollment] !== saved.value[e.enrollment]),
  )
  const marks = computed<MarkInput[]>(() =>
    roster.value.flatMap((e) => {
      const state = states.value[e.enrollment]

      return state === 'falta' || state === 'retraso'
        ? [{ enrollment: e.enrollment, type: state }]
        : []
    }),
  )

  return { roster, states, load, set, absences, lates, dirty, marks }
}
