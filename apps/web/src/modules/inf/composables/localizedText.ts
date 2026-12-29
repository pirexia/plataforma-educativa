/** Texto de un campo traducible en el idioma de la página, con caída al del centro y a `es-ES` (`ADR-062 §5.3`). */
import { i18n } from '@/i18n'

export function localizedText(value: string | Record<string, string>, fallback: string): string {
  if (typeof value === 'string') return value

  const locale = i18n.global.locale.value as string
  const key = locale === 'es' ? 'es-ES' : locale

  return value[key] ?? value[fallback] ?? value['es-ES'] ?? ''
}
