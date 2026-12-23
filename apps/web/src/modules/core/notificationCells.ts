/**
 * `REQ-COM` `api.md §1.1.1` (REQ-CORE-007): los dos `PUT` **sustituyen** el conjunto guardado (`ADR-038 §9.3`): se envían
 * las celdas que ya eran propias (`source` = `own`) más las cambiadas. Una celda heredada sin cambios no se envía, para
 * que siga heredando.
 */
import type { NotificationCell } from './types'

export function cellKey(cell: Pick<NotificationCell, 'category' | 'channel'>): string {
  return `${cell.category}|${cell.channel}`
}

export function cellsToSave<T extends NotificationCell & { source: string }>(
  loaded: readonly T[],
  values: Readonly<Record<string, boolean>>,
  own: T['source'],
): NotificationCell[] {
  return loaded
    .filter((cell) => cell.source === own || values[cellKey(cell)] !== cell.enabled)
    .map((cell) => ({
      category: cell.category,
      channel: cell.channel,
      enabled: values[cellKey(cell)],
    }))
}
