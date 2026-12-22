/** `REQ-BO-007`, `api.md §2.1`: invitación, sesión, segundo factor y reautenticación. */
import { apiFetch } from './client'
import type { Me } from './types'

export interface LoginResult {
  mfa_required: boolean
  mfa_enrollment_required?: boolean
}

export interface MfaFactor {
  public_id: string
  otpauth_uri: string
}

function post<T>(path: string, body?: object): Promise<T> {
  return apiFetch<T>(path, {
    method: 'POST',
    body: body === undefined ? undefined : JSON.stringify(body),
  })
}

export const redeemInvitation = (token: string, password: string, confirmation: string) =>
  post<null>('/admin-invitation-redemptions', {
    token,
    password,
    password_confirmation: confirmation,
  })

export const login = (email: string, password: string) =>
  post<LoginResult>('/auth/session', { email, password })

export const verifyMfa = (code: string) => post<LoginResult>('/auth/session/mfa', { code })

export const logout = () => apiFetch<null>('/auth/session', { method: 'DELETE' })

export const reauthenticate = (password: string, code: string) =>
  post<null>('/auth/reauthenticate', { password, code })

export const getMe = () => apiFetch<Me>('/me')

export const createMfaFactor = () => post<MfaFactor>('/mfa/factors')

export const confirmMfaFactor = (publicId: string, code: string) =>
  post<{ recovery_codes: string[] }>(`/mfa/factors/${encodeURIComponent(publicId)}/confirm`, {
    code,
  })
