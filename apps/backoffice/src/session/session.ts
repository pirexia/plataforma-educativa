/**
 * `REQ-BO-007`, `interfaz.md §2.4`: estado de sesión en memoria (`GET /me`). Nada se guarda en el navegador (`CA-BOUI-009`).
 * Las capacidades son comodidad de interfaz: el servidor vuelve a comprobar cada petición (`INV-002`).
 */
import { readonly, shallowRef } from 'vue'

import { getMe } from '@/api/auth'
import { problemStatus } from '@/api/problem'
import type { Me } from '@/api/types'
import { applyLocale, localeFromDomain } from '@/i18n'

const current = shallowRef<Me | null>(null)
const failure = shallowRef<unknown>(null)

export const me = readonly(current)
export const sessionFailure = readonly(failure)

export type SessionState = 'anonymous' | 'enrolment' | 'authenticated' | 'unavailable'

export async function loadSession(): Promise<SessionState> {
  try {
    const value = await getMe()

    current.value = value
    failure.value = null
    applyLocale(localeFromDomain(value.locale))

    return value.mfa_enrolled ? 'authenticated' : 'enrolment'
  } catch (error) {
    current.value = null

    if (problemStatus(error) === 401) {
      failure.value = null

      return 'anonymous'
    }

    failure.value = error

    return 'unavailable'
  }
}

export function clearSession(): void {
  current.value = null
}

export function can(capability: string): boolean {
  return current.value?.capabilities.includes(capability) ?? false
}
