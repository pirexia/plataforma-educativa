/** `REQ-BO-002`, `api.md §2.6` y `§2.7`: catálogo, matriz de un centro, vista previa y contratación, individual y masiva. */
import { apiFetch } from './client'
import type {
  ModuleChangeResult,
  ModuleDefinition,
  ModulePreview,
  ModuleRolloutInput,
  ModuleRolloutResult,
  TenantModule,
} from './types'

const tenantPath = (publicId: string, suffix: string) =>
  `/tenants/${encodeURIComponent(publicId)}/modules${suffix}`

export const listModules = async (signal?: AbortSignal): Promise<ModuleDefinition[]> =>
  (await apiFetch<{ data: ModuleDefinition[] }>('/modules', { signal })).data

export const listTenantModules = async (
  publicId: string,
  signal?: AbortSignal,
): Promise<TenantModule[]> =>
  (await apiFetch<{ data: TenantModule[] }>(tenantPath(publicId, ''), { signal })).data

export const previewTenantModule = (
  publicId: string,
  change: { module_code: string; enabled: boolean; cascade: boolean },
) =>
  apiFetch<ModulePreview>(tenantPath(publicId, '/preview'), {
    method: 'POST',
    body: JSON.stringify(change),
  })

export const putTenantModule = async (
  publicId: string,
  moduleCode: string,
  change: { enabled: boolean; reason: string; cascade: boolean },
): Promise<ModuleChangeResult> =>
  (
    await apiFetch<{ data: ModuleChangeResult }>(
      tenantPath(publicId, `/${encodeURIComponent(moduleCode)}`),
      { method: 'PUT', body: JSON.stringify(change) },
    )
  ).data

export const previewRollout = (input: Omit<ModuleRolloutInput, 'reason'>) =>
  apiFetch<ModulePreview>('/module-rollouts/preview', {
    method: 'POST',
    body: JSON.stringify(input),
  })

export const createRollout = async (
  input: ModuleRolloutInput,
  idempotencyKey: string,
): Promise<ModuleRolloutResult> =>
  (
    await apiFetch<{ data: ModuleRolloutResult }>('/module-rollouts', {
      method: 'POST',
      body: JSON.stringify(input),
      idempotencyKey,
    })
  ).data
