/** Borradores del editor de reglas (P-51): el cuerpo lleva el conjunto completo y, por regla, solo la columna de su eje. */
import type { FlagRule, FlagRuleInput, FlagScopeType } from '@/api/types'

export const SCOPE_TYPES: FlagScopeType[] = [
  'global',
  'early_adopters',
  'percentage',
  'tenant',
  'role',
]

export interface RuleDraft {
  id: number
  scope_type: FlagScopeType
  enabled: boolean
  tenant_public_id: string
  role_code: string
  percentage: string
}

let sequence = 0

export function newDraft(scopeType: FlagScopeType): RuleDraft {
  return {
    id: ++sequence,
    scope_type: scopeType,
    enabled: true,
    tenant_public_id: '',
    role_code: '',
    percentage: '',
  }
}

export function draftFrom(rule: FlagRule): RuleDraft {
  return {
    ...newDraft(rule.scope_type),
    enabled: rule.enabled,
    tenant_public_id: rule.tenant_public_id ?? '',
    role_code: rule.role_code ?? '',
    percentage: rule.percentage === null ? '' : String(rule.percentage),
  }
}

/** Campo propio del eje que falta: ayuda en cliente (`INV-010`, el servidor valida). */
export function missingField(
  draft: RuleDraft,
): 'tenant_public_id' | 'role_code' | 'percentage' | null {
  if (draft.scope_type === 'tenant') {
    return draft.tenant_public_id.trim() === '' ? 'tenant_public_id' : null
  }

  if (draft.scope_type === 'role') {
    return draft.role_code.trim() === '' ? 'role_code' : null
  }

  if (draft.scope_type === 'percentage') {
    return /^(100|[1-9]?\d)$/.test(String(draft.percentage).trim()) ? null : 'percentage'
  }

  return null
}

export function toInput(draft: RuleDraft): FlagRuleInput {
  const input: FlagRuleInput = { scope_type: draft.scope_type, enabled: draft.enabled }

  if (draft.scope_type === 'tenant') {
    input.tenant_public_id = draft.tenant_public_id.trim()
  }

  if (draft.scope_type === 'role') {
    input.role_code = draft.role_code.trim()
  }

  if (draft.scope_type === 'percentage') {
    input.percentage = Number(String(draft.percentage).trim())
  }

  return input
}
