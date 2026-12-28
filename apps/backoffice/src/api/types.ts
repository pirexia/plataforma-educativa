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
  affected_tenant_public_id: string | null
  subject_public_id: string | null
  action: string
  reason: string | null
}

export type PlatformRole = 'soporte' | 'operaciones' | 'comercial' | 'superadministrador'
export type PlatformAdminStatus = 'activo' | 'suspendido'

/** `api.md §2.2`: nunca viaja la contraseña. */
export interface PlatformAdmin extends PlatformAdminSummary {
  status: PlatformAdminStatus
  locale: DomainLocale
  roles: PlatformRole[]
  mfa_enrolled: boolean
  last_login_at: string | null
  created_at: string | null
}

export interface NewPlatformAdmin {
  email: string
  name: string
  locale: DomainLocale
  role: PlatformRole
}

/** `api.md §2.3`. */
export interface IpAllowlistEntry {
  public_id: string
  cidr: string
  description: string
  enabled: boolean
  created_at: string | null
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

/** `api.md §2.6.1`. `name_key` llega sin traducir: la SPA tiene las claves `modules.<code>`. */
export interface ModuleDefinition {
  code: string
  name_key: string
  phase: unknown
  essential: boolean
  depends_on: string[]
  retired_at: string | null
}

export type ModuleState = 'esencial' | 'contratado' | 'no_contratado'

/** `api.md §2.6.2`. */
export interface TenantModule {
  code: string
  state: ModuleState
  enabled_at: string | null
  disabled_at: string | null
  reason: string | null
  depends_on: string[]
  missing_dependencies: string[]
  dependent_modules: string[]
}

/** `api.md §2.7`: sin envoltorio `data`. */
export interface ModulePreview {
  affected_tenants: number
  modules_to_contract: string[]
  modules_to_decontract: string[]
  cascaded_dependencies: string[]
  blocked: { module_code: string; reason_code: string }[]
  impact: { users_affected: number; screens_removed: string[]; integrations_disabled: string[] }
}

/** `api.md §2.6.3`. */
export interface ModuleChangeResult {
  tenant_public_id: string
  applied: { code: string; enabled: boolean; cascaded: boolean }[]
  unchanged: string[]
  cache_invalidated: boolean
}

export interface ModuleRolloutInput {
  module_code: string
  enabled: boolean
  reason: string
  cascade: boolean
  tenant_public_ids: string[]
}

/** `api.md §2.6.4`: los dos `202`. */
export type ModuleRolloutResult =
  | { type: 'module_rollout'; state: string; module_code: string; tenants: number }
  | { type: 'dual_authorization'; public_id: string; status: string; action: string }

/** `api.md §2.10.1`: un bloque o un campo ausente no se ha medido; no es un cero (`RN-BO-83`). */
export interface TenantJobs {
  queued: number
  failed: number
  failed_recent: number
  failed_recent_hours: number
  last_failed_at?: string
}

export interface TenantHealth {
  platform?: { version: string; migrations: { name: string; batch: number }[] }
  tenant?: {
    status: TenantStatus
    suspended_at: string | null
    grace_period_ends_at: string | null
    grace_period_expired_at: string | null
    provisioning: { state: ProvisioningState }
  }
  jobs?: TenantJobs
  platform_incident?: { action: string; occurred_at: string }
  modules?: {
    contracted: number
    dependency_inconsistencies: { module_code: string; missing_dependencies: string[] }[]
  }
}

/** `api.md §2.10.2`. Nunca trae el `payload` ni la traza (`RN-BO-84`). */
export interface FailedJob {
  uuid: string
  job_class: string | null
  queue: string
  connection: string
  failed_at: string
  exception_class: string | null
  exception_message: string | null
}

/** `api.md §2.10.4`: altas, bajas y eliminaciones son series separadas y nunca se suman (`RN-BO-92`). */
export interface PlatformMetrics {
  tenants_by_status: Record<TenantStatus, number>
  period: { from: string; to: string }
  created: number
  closed: number
  deleted: number
}

/** `api.md §2.10.5`. Sin `contracted_tenants` en los esenciales (`RN-BO-93`). */
export interface ModuleAdoption {
  of_tenants: number
  data: {
    module_code: string
    phase: number
    essential: boolean
    retired: boolean
    contracted_tenants?: number
  }[]
}

/** `api.md §2.11`: el catálogo lo materializa el código; `rules_count` solo es fiable en el listado. */
export type FlagStatus = 'activo' | 'forced_off'

export type FlagScopeType = 'global' | 'tenant' | 'early_adopters' | 'percentage' | 'role'

export interface FeatureFlagSummary {
  key: string
  module_code: string | null
  name_key: string
  description_key: string
  rollout_unit: string
  status: FlagStatus
  status_reason: string | null
  rules_version: number
  retired_at: string | null
  rules_count: number
}

/** `api.md §2.11.1`: una regla lleva solo la columna de su eje. */
export interface FlagRuleInput {
  scope_type: FlagScopeType
  enabled: boolean
  tenant_public_id?: string
  role_code?: string
  percentage?: number
}

export interface FlagRule {
  public_id: string
  scope_type: FlagScopeType
  tenant_public_id: string | null
  role_code: string | null
  percentage: number | null
  enabled: boolean
  reason: string | null
}

export interface FeatureFlagDetail extends FeatureFlagSummary {
  rules: FlagRule[]
}

/** `api.md §2.13`: las listas `newly_*` llegan vacías si superan el umbral del servidor (50); `*_total` da el recuento. */
export interface FlagImpact {
  rollout_unit: string
  exposed_tenants: number
  total_tenants: number
  newly_exposed_total: number
  newly_hidden_total: number
  newly_exposed: string[]
  newly_hidden: string[]
  by_rule: Record<string, number>
  role_filter: string[]
}

export interface FlagRulesResult {
  key: string
  rules_version: number
  rules: FlagRule[]
  impact: FlagImpact
}

export interface FlagStateResult {
  key: string
  status: FlagStatus
  status_reason: string | null
  rules_version: number
}

/** `matched_by` es un enumerado extensible (`ADR-038 §7.3`). */
export interface TenantFlag {
  key: string
  enabled: boolean
  matched_by: string
}
