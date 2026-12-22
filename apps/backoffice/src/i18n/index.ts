/**
 * `INV-009`, `interfaz.md §2.6`, `ADR-096` punto 3: i18n propio del backoffice con la misma forma que el de `apps/web`
 * (`i18n` y `useT`, que usa la copia de `data-table`). Sin selector ni persistencia (`OPEN-BO-UI-05` A): manda el `locale` de
 * `GET /me`; antes de la sesión, el idioma del navegador acotado a los cuatro.
 */
import { createI18n, useI18n, type Composer } from 'vue-i18n'
import es from './locales/es.json'
import en from './locales/en.json'
import de from './locales/de.json'
import fr from './locales/fr.json'

export const SUPPORTED_LOCALES = ['es', 'en', 'de', 'fr'] as const

export type SupportedLocale = (typeof SUPPORTED_LOCALES)[number]

export const DEFAULT_LOCALE: SupportedLocale = 'es'

/** `platform_admins.locale` (ADR-021). Único punto de correspondencia con el código de `vue-i18n`. */
export type DomainLocale = 'es-ES' | 'en' | 'de' | 'fr'

export function localeFromDomain(value: DomainLocale): SupportedLocale {
  return value === 'es-ES' ? 'es' : value
}

export function resolveInitialLocale(
  candidates: readonly string[] = navigator.languages,
): SupportedLocale {
  for (const candidate of candidates) {
    const primary = candidate.split('-')[0]?.toLowerCase()

    if (SUPPORTED_LOCALES.includes(primary as SupportedLocale)) {
      return primary as SupportedLocale
    }
  }

  return DEFAULT_LOCALE
}

export const i18n = createI18n({
  legacy: false,
  locale: resolveInitialLocale(),
  fallbackLocale: DEFAULT_LOCALE,
  messages: { es, en, de, fr },
})

export function applyLocale(locale: SupportedLocale): void {
  i18n.global.locale.value = locale
  document.documentElement.lang = locale
}

export function useT(): Composer['t'] {
  const { t } = useI18n()

  return t
}
