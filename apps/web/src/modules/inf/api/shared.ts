import { apiFetch } from '@/api/client'
import type { PublicId } from '../types'

export function query(params: object): string {
  const search = new URLSearchParams()

  for (const [key, value] of Object.entries(params)) {
    if (value !== undefined && value !== null && value !== '') search.set(key, String(value))
  }

  const text = search.toString()

  return text ? `?${text}` : ''
}

export const id = (value: PublicId): string => encodeURIComponent(value)

export const send = <T>(
  url: string,
  method: 'POST' | 'PATCH',
  body: unknown,
  headers?: HeadersInit,
) => apiFetch<T>(url, { method, body: JSON.stringify(body), ...(headers ? { headers } : {}) })

export const remove = (url: string) => apiFetch<void>(url, { method: 'DELETE' })
