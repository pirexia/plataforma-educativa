/**
 * `api.md §2.4.2`, `RN-BO-12`, `permisos.md §4.3`: matriz de transiciones con la capacidad de cada arista (la misma que
 * `TenantTransitionCapability`). Solo decide qué se ofrece: el servidor vuelve a comprobarlo (`INV-002`).
 */
import type { TenantStatus } from '@/api/types'

export interface Transition {
  id: 'suspend' | 'reactivate' | 'close' | 'rescue' | 'delete'
  to: TenantStatus
  capability: string
}

const MATRIX: Partial<Record<TenantStatus, Transition[]>> = {
  activo: [
    { id: 'suspend', to: 'suspendido', capability: 'tenant.suspender' },
    { id: 'close', to: 'en_baja', capability: 'tenant.baja' },
  ],
  suspendido: [{ id: 'reactivate', to: 'activo', capability: 'tenant.suspender' }],
  en_baja: [
    { id: 'rescue', to: 'activo', capability: 'tenant.baja' },
    { id: 'delete', to: 'eliminado', capability: 'tenant.eliminar' },
  ],
}

export function transitionsFrom(
  status: TenantStatus,
  can: (capability: string) => boolean,
): Transition[] {
  return (MATRIX[status] ?? []).filter((transition) => can(transition.capability))
}
