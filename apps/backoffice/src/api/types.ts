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
  created_at: string | null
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
