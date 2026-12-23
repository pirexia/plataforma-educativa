import { shallowRef } from 'vue'
import { apiFetch } from '@/api/client'
import { buildQuery } from './shared'
import type {
  AppNotification,
  CursorPaginated,
  NotificationCell,
  NotificationDelivery,
  NotificationPreference,
  NotificationSettings,
  NotificationSettingsPayload,
  Paginated,
  PublicId,
} from '../types'

/** REQ-CORE-007, `REQ-COM` `api.md §1.1`: avisos propios, preferencias, ajustes del centro y traza de entregas. */

export function listMyNotifications(
  params: { cursor?: string; limit?: number } = {},
): Promise<CursorPaginated<AppNotification>> {
  return apiFetch<CursorPaginated<AppNotification>>(`/me/notifications${buildQuery(params)}`)
}

export async function markNotificationRead(publicId: PublicId): Promise<AppNotification> {
  const { data } = await apiFetch<{ data: AppNotification }>(`/me/notifications/${publicId}/read`, {
    method: 'POST',
  })

  return data
}

export async function markAllNotificationsRead(): Promise<number> {
  const { data } = await apiFetch<{ data: { updated: number } }>('/me/notifications/read-all', {
    method: 'POST',
  })

  return data.updated
}

/** Recuento de la campana, compartido con las pantallas de avisos. Solo en memoria. */
export const unreadNotificationCount = shallowRef(0)

let countInFlight: Promise<void> | null = null

/**
 * `RN-COM-18`: el sondeo no refresca la sesión en el servidor. Una sola consulta en vuelo; un fallo (sin red, `429`) se
 * ignora y se reintenta en el siguiente sondeo. El `401` lo trata `apiFetch`.
 */
export function refreshUnreadNotificationCount(): Promise<void> {
  countInFlight ??= apiFetch<{ data: { count: number } }>('/me/notifications/unread-count')
    .then(({ data }) => {
      unreadNotificationCount.value = data.count
    })
    .catch(() => undefined)
    .finally(() => {
      countInFlight = null
    })

  return countInFlight
}

export async function getNotificationPreferences(): Promise<NotificationPreference[]> {
  const { data } = await apiFetch<{ data: NotificationPreference[] }>(
    '/me/notification-preferences',
  )

  return data
}

/** `ADR-038 §9.3`: sustituye el conjunto guardado; `[]` restablece todo. */
export async function putNotificationPreferences(
  preferences: NotificationCell[],
): Promise<NotificationPreference[]> {
  const { data } = await apiFetch<{ data: NotificationPreference[] }>(
    '/me/notification-preferences',
    { method: 'PUT', body: JSON.stringify({ preferences }) },
  )

  return data
}

export async function getNotificationSettings(): Promise<NotificationSettings> {
  const { data } = await apiFetch<{ data: NotificationSettings }>('/notification-settings')

  return data
}

export async function putNotificationSettings(
  payload: NotificationSettingsPayload,
): Promise<NotificationSettings> {
  const { data } = await apiFetch<{ data: NotificationSettings }>('/notification-settings', {
    method: 'PUT',
    body: JSON.stringify(payload),
  })

  return data
}

export interface ListNotificationDeliveriesParams {
  page?: number
  per_page?: number
  status?: string
  channel?: string
  recipient?: PublicId
  from?: string
  to?: string
}

export function listNotificationDeliveries(
  params: ListNotificationDeliveriesParams = {},
): Promise<Paginated<NotificationDelivery>> {
  return apiFetch<Paginated<NotificationDelivery>>(
    `/notification-deliveries${buildQuery({ ...params })}`,
  )
}
