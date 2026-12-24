/**
 * `interfaz-1.16-d.md §6.3`, `IU-8`: valores de una calificación numérica. Llegan como cadena con punto, se muestran con
 * el separador del idioma y **no se redondean**. La validación de aquí es solo ayuda: decide el servidor (`INV-010`).
 */
import type { GradingScaleInfo } from '../types'

export function decimalSeparator(locale: string): string {
  return new Intl.NumberFormat(locale).formatToParts(1.5)[1]?.value ?? '.'
}

export function localized(value: string | null | undefined, locale: string): string {
  return value == null ? '' : value.replace('.', decimalSeparator(locale))
}

/** Lo que se envía: sin espacios y con punto; vacío = `null`. */
export function canonical(draft: string): string | null {
  const text = draft.trim().replace(',', '.')

  return text === '' ? null : text
}

export function sameValue(draft: string, saved: string | null): boolean {
  const next = canonical(draft)

  if (next === null || saved === null) return next === saved

  return Number.isFinite(Number(next)) ? Number(next) === Number(saved) : next === saved
}

export type ValueProblem = 'format' | 'range' | 'decimals'

export function valueProblem(draft: string, scale: GradingScaleInfo | null): ValueProblem | null {
  const text = canonical(draft)

  if (text === null || scale === null) return null
  if (!/^-?\d+(\.\d+)?$/.test(text)) return 'format'
  if (
    (scale.min_value !== null && Number(text) < Number(scale.min_value)) ||
    (scale.max_value !== null && Number(text) > Number(scale.max_value))
  ) {
    return 'range'
  }

  return (text.split('.')[1]?.length ?? 0) > (scale.decimals ?? 2) ? 'decimals' : null
}
