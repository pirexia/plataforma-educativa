/** Formas de `/api/platform/v1` que usa la interfaz (`api.md`). La API responde sin envoltorio `data` salvo en los listados. */
import type { DomainLocale } from '@/i18n'

export interface Me {
  public_id: string
  email: string
  name: string
  status: string
  locale: DomainLocale
  roles: string[]
  mfa_enrolled: boolean
  /** Calculadas en el servidor desde el mapa único (`OPEN-BO-UI-02` A). */
  capabilities: string[]
}

export type TenantStatus = 'en_alta' | 'activo' | 'suspendido' | 'en_baja' | 'eliminado'
export type ProvisioningState = 'en_curso' | 'fallido' | 'completado'

export interface Tenant {
  public_id: string
  slug: string
  name: string
  status: TenantStatus
  provisioning: { state: ProvisioningState; started_at: string | null }
  suspended_at: string | null
  suspension_message: string | null
  grace_period_ends_at: string | null
  grace_period_expired_at: string | null
  created_at: string | null
}

/** `api.md §2.4.3`. */
export interface ClonedTenant extends Tenant {
  cloned_from: { tenant_public_id: string; copied: string[]; not_copied: string[] }
}

export type NewClone = Omit<NewTenant, 'settings'>

export interface LifecycleEvent {
  public_id: string
  from_status: TenantStatus | null
  to_status: TenantStatus
  /** Texto libre, o clave de catálogo en las transiciones del sistema (`RN-BO-54`). */
  reason: string
  occurred_at: string
  performed_by: string | null
}

export interface AdminActionLogEntry {
  public_id: string
  occurred_at: string
  actor_type: 'platform_admin' | 'system' | 'console'
  actor_platform_admin_public_id: string | null
  action: string
  reason: string | null
}

export interface TransitionInput {
  to_status: TenantStatus
  reason: string
  suspension_message?: string
  confirmation_name?: string
}

export interface NewTenant {
  name: string
  slug: string
  reason: string
  settings: {
    default_locale: DomainLocale
    active_locales: DomainLocale[]
    timezone: string
    currency: string
    autonomous_community: string
  }
  administrator: { email: string; given_name: string; family_name: string }
}

export type DualAuthorizationStatus =
  'pendiente' | 'aprobada' | 'rechazada' | 'caducada' | 'ejecutada' | 'fallida'

export type DualAuthorizationAction =
  'tenant.eliminar' | 'tenant.baja' | 'modulo.descontratar_masivo'

/** `api.md §2.8`: `payload` es lo congelado, tal cual. */
export interface DualAuthorization {
  public_id: string
  action: DualAuthorizationAction
  payload: Record<string, unknown>
  reason: string
  requested_by: string | null
  requested_at: string
  expires_at: string
  status: DualAuthorizationStatus
  approved_by?: string | null
  approved_at: string | null
  resolution_reason: string | null
  executed_at: string | null
  execution_error: string | null
}

export interface PlatformAdminSummary {
  public_id: string
  name: string
  email: string
}
