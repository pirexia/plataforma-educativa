/** `REQ-BO-005`, `api.md §2.11`-`§2.14`: catálogo, reglas, interruptor, *flags* de un centro y *early adopter*. */
import type { DataTablePageResponse, DataTableQuery } from '@/data-table'
import { apiFetch } from './client'
import type {
  FeatureFlagDetail,
  FeatureFlagSummary,
  FlagImpact,
  FlagRuleInput,
  FlagRulesResult,
  FlagStateResult,
  FlagStatus,
  TenantFlag,
} from './types'

export function listFlags(
  query: DataTableQuery,
  signal?: AbortSignal,
): Promise<DataTablePageResponse<FeatureFlagSummary>> {
  const params = new URLSearchParams()

  for (const [key, value] of Object.entries({
    ...query.filters,
    q: query.q,
    page: query.page,
    per_page: query.per_page,
  })) {
    if (value !== undefined && value !== '') {
      params.set(key, String(value))
    }
  }

  const suffix = params.toString()

  return apiFetch(`/feature-flags${suffix === '' ? '' : `?${suffix}`}`, { signal })
}

const flagPath = (key: string, suffix = '') => `/feature-flags/${encodeURIComponent(key)}${suffix}`

export const getFlag = async (key: string): Promise<FeatureFlagDetail> =>
  (await apiFetch<{ data: FeatureFlagDetail }>(flagPath(key))).data

/** Sin envoltorio `data`: no escribe nada (`api.md §2.13`). */
export const previewFlagRules = (key: string, rules: FlagRuleInput[]) =>
  apiFetch<FlagImpact>(flagPath(key, '/rules/preview'), {
    method: 'POST',
    body: JSON.stringify({ rules }),
  })

/** El conjunto **completo** de reglas (`RN-BO-104`); la reautenticación la pide el `403` en el cliente HTTP. */
export const putFlagRules = async (
  key: string,
  reason: string,
  rules: FlagRuleInput[],
): Promise<FlagRulesResult> =>
  (
    await apiFetch<{ data: FlagRulesResult }>(flagPath(key, '/rules'), {
      method: 'PUT',
      body: JSON.stringify({ reason, rules }),
    })
  ).data

export const putFlagState = async (
  key: string,
  status: FlagStatus,
  reason: string,
): Promise<FlagStateResult> =>
  (
    await apiFetch<{ data: FlagStateResult }>(flagPath(key, '/state'), {
      method: 'PUT',
      body: JSON.stringify({ status, reason }),
    })
  ).data

export const listTenantFlags = async (
  publicId: string,
  signal?: AbortSignal,
): Promise<TenantFlag[]> =>
  (
    await apiFetch<{ data: TenantFlag[] }>(
      `/tenants/${encodeURIComponent(publicId)}/feature-flags`,
      { signal },
    )
  ).data

export const putEarlyAdopter = async (
  publicId: string,
  earlyAdopter: boolean,
  reason: string,
): Promise<{ tenant_public_id: string; early_adopter_since: string | null }> =>
  (
    await apiFetch<{ data: { tenant_public_id: string; early_adopter_since: string | null } }>(
      `/tenants/${encodeURIComponent(publicId)}/early-adopter`,
      { method: 'PUT', body: JSON.stringify({ early_adopter: earlyAdopter, reason }) },
    )
  ).data
