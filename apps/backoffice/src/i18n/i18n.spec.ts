// INV-009, CA-BOUI-014 (REQ-BO-007): paridad de claves en los cuatro idiomas y correspondencia con `platform_admins.locale`.
import { describe, expect, it } from 'vitest'

import de from './locales/de.json'
import en from './locales/en.json'
import es from './locales/es.json'
import fr from './locales/fr.json'
import { localeFromDomain, resolveInitialLocale } from '.'

function keys(tree: object, prefix = ''): string[] {
  return Object.entries(tree).flatMap(([key, value]) =>
    typeof value === 'object' && value !== null
      ? keys(value, `${prefix}${key}.`)
      : [`${prefix}${key}`],
  )
}

describe('i18n del backoffice', () => {
  it.each([
    ['en', en],
    ['de', de],
    ['fr', fr],
  ])('%s tiene las mismas claves que es', (_, messages) => {
    expect(keys(messages).sort()).toEqual(keys(es).sort())
  })

  it('traduce es-ES a es y acota el idioma del navegador a los cuatro', () => {
    expect(localeFromDomain('es-ES')).toBe('es')
    expect(localeFromDomain('fr')).toBe('fr')
    expect(resolveInitialLocale(['it-IT', 'de-AT'])).toBe('de')
    expect(resolveInitialLocale(['it'])).toBe('es')
  })
})
