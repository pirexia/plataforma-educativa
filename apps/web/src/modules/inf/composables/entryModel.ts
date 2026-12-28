/** Modelo del formulario de anotación: cadenas vacías mientras no se elige nada. */
import type { DailyEntry, EntryFields, EntryInput, EntryKind } from '../types'

export interface EntryModel {
  kind: EntryKind
  occurred_at: string
  meal_service: string
  meal_amount: string
  sleep_minutes: string
  sleep_quality: string
  hygiene_kind: string
  supply_item: string
  detail: string
}

export function emptyEntry(kind: EntryKind = 'comida'): EntryModel {
  return {
    kind,
    occurred_at: '',
    meal_service: '',
    meal_amount: '',
    sleep_minutes: '',
    sleep_quality: '',
    hygiene_kind: '',
    supply_item: '',
    detail: '',
  }
}

export function modelOf(entry: DailyEntry): EntryModel {
  return {
    kind: entry.kind,
    occurred_at: entry.occurred_at ?? '',
    meal_service: entry.meal_service ?? '',
    meal_amount: entry.meal_amount ?? '',
    sleep_minutes: entry.sleep_minutes === null ? '' : String(entry.sleep_minutes),
    sleep_quality: entry.sleep_quality ?? '',
    hygiene_kind: entry.hygiene_kind ?? '',
    supply_item: entry.supply_item ?? '',
    detail: entry.detail ?? '',
  }
}

/** Solo los campos del tipo elegido (`422 field_not_allowed_for_kind`); los vacíos van `null`. */
export function fieldsOf(model: EntryModel): EntryFields {
  const of = (kind: EntryKind, value: string): string | null =>
    model.kind === kind && value !== '' ? value : null

  return {
    occurred_at: model.occurred_at || null,
    meal_service: of('comida', model.meal_service),
    meal_amount: of('comida', model.meal_amount),
    sleep_minutes:
      model.kind === 'descanso' && model.sleep_minutes !== '' ? Number(model.sleep_minutes) : null,
    sleep_quality: of('descanso', model.sleep_quality),
    hygiene_kind: of('higiene', model.hygiene_kind),
    supply_item: of('reposicion', model.supply_item),
    detail: model.detail.trim() || null,
  }
}

export const inputOf = (model: EntryModel): EntryInput => ({
  kind: model.kind,
  ...fieldsOf(model),
})
