import { createI18n, useI18n, type Composer } from 'vue-i18n'
import es from './locales/es.json'
import en from './locales/en.json'
import de from './locales/de.json'
import fr from './locales/fr.json'
import coreEs from '@/modules/core/locales/es.json'
import coreEn from '@/modules/core/locales/en.json'
import coreDe from '@/modules/core/locales/de.json'
import coreFr from '@/modules/core/locales/fr.json'
import cursoEs from '@/modules/curso/locales/es.json'
import cursoEn from '@/modules/curso/locales/en.json'
import cursoDe from '@/modules/curso/locales/de.json'
import cursoFr from '@/modules/curso/locales/fr.json'
import acadEs from '@/modules/acad/locales/es.json'
import acadEn from '@/modules/acad/locales/en.json'
import acadDe from '@/modules/acad/locales/de.json'
import acadFr from '@/modules/acad/locales/fr.json'
import authEs from '@/modules/auth/locales/es.json'
import authEn from '@/modules/auth/locales/en.json'
import authDe from '@/modules/auth/locales/de.json'
import authFr from '@/modules/auth/locales/fr.json'
import famUnitEs from '@/modules/fam-unit/locales/es.json'
import famUnitEn from '@/modules/fam-unit/locales/en.json'
import famUnitDe from '@/modules/fam-unit/locales/de.json'
import famUnitFr from '@/modules/fam-unit/locales/fr.json'
import asistenciaEs from '@/modules/asistencia/locales/es.json'
import asistenciaEn from '@/modules/asistencia/locales/en.json'
import asistenciaDe from '@/modules/asistencia/locales/de.json'
import asistenciaFr from '@/modules/asistencia/locales/fr.json'
import califEs from '@/modules/calif/locales/es.json'
import infEs from '@/modules/inf/locales/es.json'
import califEn from '@/modules/calif/locales/en.json'
import infEn from '@/modules/inf/locales/en.json'
import califDe from '@/modules/calif/locales/de.json'
import infDe from '@/modules/inf/locales/de.json'
import califFr from '@/modules/calif/locales/fr.json'
import infFr from '@/modules/inf/locales/fr.json'
import alumEs from '@/modules/alum/locales/es.json'
import alumEn from '@/modules/alum/locales/en.json'
import alumDe from '@/modules/alum/locales/de.json'
import alumFr from '@/modules/alum/locales/fr.json'
import prlEs from '@/modules/prl/locales/es.json'
import prlEn from '@/modules/prl/locales/en.json'
import prlDe from '@/modules/prl/locales/de.json'
import prlFr from '@/modules/prl/locales/fr.json'

/**
 * ADR-021/INV-009: es (por defecto), en, de, fr. `es` es el único
 * `fallbackLocale` — si falta una clave en otro idioma, se ve en español
 * antes que en blanco, nunca la clave cruda.
 */
export const SUPPORTED_LOCALES = ['es', 'en', 'de', 'fr'] as const

export type SupportedLocale = (typeof SUPPORTED_LOCALES)[number]

export const DEFAULT_LOCALE: SupportedLocale = 'es'

/**
 * REQ-AUTH (1.2): el vocabulario de idioma del dominio —
 * `tenant_settings.default_locale`/`active_locales`, `Person.locale`
 * (ADR-021: `'es-ES' | 'en' | 'de' | 'fr'`)— no coincide con el código de
 * `vue-i18n` para el español (`'es'`, no `'es-ES'`). Único punto de
 * conversión entre ambos vocabularios; nace aquí porque es el primer
 * consumidor que necesita cruzar el idioma de un recurso de la API con el
 * catálogo de mensajes de la SPA (branding público, antes de que haya
 * sesión de la que leer `person.locale`).
 */
export type DomainLocale = 'es-ES' | 'en' | 'de' | 'fr'

export function localeFromDomain(value: DomainLocale): SupportedLocale {
  return value === 'es-ES' ? 'es' : value
}

const STORAGE_KEY = 'plataforma.locale'

function isSupportedLocale(value: string | null | undefined): value is SupportedLocale {
  return SUPPORTED_LOCALES.includes(value as SupportedLocale)
}

/**
 * Preferencia persistida (localStorage, hasta que exista sesión de
 * usuario con preferencia propia en REQ-AUTH/1.2) > negociación del
 * navegador > es. Nunca lanza: un valor inesperado cae al valor por
 * defecto en vez de romper el arranque de la SPA.
 */
export function resolveInitialLocale(): SupportedLocale {
  const stored = getStoredLocale()

  if (stored) {
    return stored
  }

  for (const candidate of navigator.languages ?? [navigator.language]) {
    const primaryTag = candidate.split('-')[0]?.toLowerCase()

    if (isSupportedLocale(primaryTag)) {
      return primaryTag
    }
  }

  return DEFAULT_LOCALE
}

/**
 * Elección guardada (`plataforma.locale`) si es un idioma soportado; si no,
 * `null`. Nunca lanza (`RN-UI-15`: la precedencia de las pantallas públicas
 * la necesita sin el recurso del navegador ni el idioma por defecto).
 */
export function getStoredLocale(): SupportedLocale | null {
  try {
    const stored = window.localStorage.getItem(STORAGE_KEY)

    return isSupportedLocale(stored) ? stored : null
  } catch {
    return null
  }
}

export function persistLocale(locale: SupportedLocale): void {
  window.localStorage.setItem(STORAGE_KEY, locale)
}

/**
 * Cada módulo aporta su propio `locales/{es,en,de,fr}.json`
 * (funcional.md §1.11 de REQ-CORE); este es el único punto donde se
 * ensamblan en el catálogo global de `vue-i18n`, bajo su propio espacio
 * de nombres (`core`) para que no colisione con el de otro módulo.
 */
export const i18n = createI18n({
  legacy: false,
  locale: resolveInitialLocale(),
  fallbackLocale: DEFAULT_LOCALE,
  messages: {
    es: {
      ...es,
      ...coreEs,
      ...cursoEs,
      ...acadEs,
      ...authEs,
      ...famUnitEs,
      ...alumEs,
      ...prlEs,
      ...asistenciaEs,
      ...califEs,
      ...infEs,
    },
    en: {
      ...en,
      ...coreEn,
      ...cursoEn,
      ...acadEn,
      ...authEn,
      ...famUnitEn,
      ...alumEn,
      ...prlEn,
      ...asistenciaEn,
      ...califEn,
      ...infEn,
    },
    de: {
      ...de,
      ...coreDe,
      ...cursoDe,
      ...acadDe,
      ...authDe,
      ...famUnitDe,
      ...alumDe,
      ...prlDe,
      ...asistenciaDe,
      ...califDe,
      ...infDe,
    },
    fr: {
      ...fr,
      ...coreFr,
      ...cursoFr,
      ...acadFr,
      ...authFr,
      ...famUnitFr,
      ...alumFr,
      ...prlFr,
      ...asistenciaFr,
      ...califFr,
      ...infFr,
    },
  },
})

/**
 * Aplica el idioma sin guardarlo: la resolución automática de las pantallas
 * públicas no es una elección del usuario y no debe escribir
 * `plataforma.locale` (issue #674, `RN-UI-15`).
 */
export function applyLocale(locale: SupportedLocale): void {
  i18n.global.locale.value = locale
  document.documentElement.lang = locale
}

/** Elección explícita: aplica y guarda `plataforma.locale`. */
export function setLocale(locale: SupportedLocale): void {
  applyLocale(locale)
  persistLocale(locale)
}

/**
 * Único punto de contacto de un componente con `vue-i18n` (`RNF-MANT-007`,
 * `CLAUDE.md §1`: toda dependencia externa se envuelve tras una interfaz
 * propia). No reimplementa el *composable* — sería reescribir `vue-i18n`
 * entero para una envoltura sin valor — pero sí es el único sitio del que
 * un componente importa: si la librería se sustituyera, este fichero es
 * el único que cambiaría, ningún componente lo notaría.
 */
export function useT(): Composer['t'] {
  const { t } = useI18n()

  return t
}
