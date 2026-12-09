/**
 * REQ-PRL-004 (1.14c-b), `RN-PRL-21`/`-22`/`-23`/`-25`. Los errores de dominio de la salida autónoma se muestran con
 * texto **traducido por la SPA** a partir del código del servidor (`errors.<campo>[].code`), nunca el código crudo; el
 * motivo de `student_not_eligible` (`params.reason`) se traduce aparte. Un código desconocido (catálogo ampliado) cae al
 * `message` que ya trae el servidor.
 */
import { problemEntries } from './problem'

const PREFIX = 'fam_unit.autonomous_exit.'
const KNOWN = [
  'guardian_not_eligible',
  'text_not_published',
  'valid_from_in_past',
  'already_active',
  'invalid_transition',
]
const REASONS = ['not_student', 'no_stage', 'first_cycle', 'no_rule']

/** Texto traducido del primer error de dominio de la salida autónoma de `err`, o `null` si no hay ninguno. */
export function autonomousExitErrorText(err: unknown, t: (key: string) => string): string | null {
  for (const entry of problemEntries(err)) {
    const { code: fullCode } = entry

    if (fullCode === null || !fullCode.startsWith(PREFIX)) {
      continue
    }

    const code = fullCode.slice(PREFIX.length)

    if (KNOWN.includes(code)) {
      return t(`famUnit.autonomousExit.errors.${code}`)
    }

    if (code === 'student_not_eligible') {
      const reason = String(entry.params.reason ?? '')

      return t(
        `famUnit.autonomousExit.errors.student_not_eligible.${REASONS.includes(reason) ? reason : 'other'}`,
      )
    }

    return entry.message
  }

  return null
}
