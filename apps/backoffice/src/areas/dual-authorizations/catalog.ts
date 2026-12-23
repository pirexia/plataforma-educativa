/** Catálogos cerrados de la doble autorización (`datos.md §3`, `permisos.md §5.2`). */
import type { DualAuthorizationAction, DualAuthorizationStatus } from '@/api/types'

export const STATUSES: DualAuthorizationStatus[] = [
  'pendiente',
  'aprobada',
  'rechazada',
  'caducada',
  'ejecutada',
  'fallida',
]

/**
 * No existe `autorizacion.aprobar`: aprobar o rechazar exige la capacidad de la acción autorizada (la misma correspondencia que
 * `DualAuthorizationCapability`). Solo decide qué se ofrece: el servidor vuelve a comprobarlo (`INV-002`).
 */
export const ACTION_CAPABILITY: Record<DualAuthorizationAction, string> = {
  'tenant.eliminar': 'tenant.eliminar',
  'tenant.baja': 'tenant.baja',
  'modulo.descontratar_masivo': 'modulo.contratar_masivo',
}

export const ACTIONS = Object.keys(ACTION_CAPABILITY) as DualAuthorizationAction[]
