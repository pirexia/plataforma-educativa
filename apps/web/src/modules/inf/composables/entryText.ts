/** Resumen de una anotación en el idioma activo (vocabularios cerrados, `RN-INF-22`). */
import type { DailyEntry } from '../types'

type Translate = (key: string, params?: Record<string, unknown>) => string

export function entryText(entry: DailyEntry, t: Translate): string {
  const parts: string[] = []

  if (entry.meal_service) parts.push(t(`inf.mealService.${entry.meal_service}`))
  if (entry.meal_amount) parts.push(t(`inf.mealAmount.${entry.meal_amount}`))
  if (entry.sleep_minutes !== null)
    parts.push(t('inf.daily.minutes', { count: entry.sleep_minutes }))
  if (entry.sleep_quality) parts.push(t(`inf.sleepQuality.${entry.sleep_quality}`))
  if (entry.hygiene_kind) parts.push(t(`inf.hygieneKind.${entry.hygiene_kind}`))
  if (entry.supply_item) parts.push(t(`inf.supplyItem.${entry.supply_item}`))
  if (entry.detail) parts.push(entry.detail)

  const text = parts.join(' · ')

  return entry.occurred_at ? `${entry.occurred_at} · ${text}` : text
}
