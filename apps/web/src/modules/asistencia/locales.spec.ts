/**
 * `INV-009` (`REQ-ACAD-003`, `1.13-a2` T3): las cuatro lenguas de `asistencia` tienen las mismas claves y ninguna vacía, y toda
 * clave `asistencia.*` usada como literal en el código de producción del módulo existe. (`npm run lint:i18n` cubre los literales
 * visibles en plantillas.)
 */
import { readdirSync, readFileSync, statSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import es from './locales/es.json'
import en from './locales/en.json'
import de from './locales/de.json'
import fr from './locales/fr.json'

type Tree = { [key: string]: string | Tree }

function flatten(tree: Tree, prefix = ''): Record<string, string> {
  const flat: Record<string, string> = {}

  for (const [key, value] of Object.entries(tree)) {
    const path = prefix ? `${prefix}.${key}` : key

    if (typeof value === 'string') {
      flat[path] = value
    } else {
      Object.assign(flat, flatten(value, path))
    }
  }

  return flat
}

const LOCALES = { es, en, de, fr } as unknown as Record<string, Tree>

function sourceFiles(dir: string): string[] {
  const files: string[] = []

  for (const entry of readdirSync(dir)) {
    const full = resolve(dir, entry)

    if (statSync(full).isDirectory()) {
      files.push(...sourceFiles(full))
    } else if ((entry.endsWith('.ts') || entry.endsWith('.vue')) && !entry.endsWith('.spec.ts')) {
      files.push(full)
    }
  }

  return files
}

describe('INV-009: las cuatro lenguas de asistencia tienen las mismas claves', () => {
  const reference = Object.keys(flatten(LOCALES.es!)).sort()

  it.each(['en', 'de', 'fr'])('%s tiene exactamente las claves de es', (locale) => {
    expect(Object.keys(flatten(LOCALES[locale]!)).sort()).toEqual(reference)
  })

  it.each(['es', 'en', 'de', 'fr'])('%s no tiene valores vacíos', (locale) => {
    const empty = Object.entries(flatten(LOCALES[locale]!)).filter(
      ([, value]) => value.trim() === '',
    )

    expect(empty).toEqual([])
  })

  it('toda clave asistencia.* usada en el código del módulo existe', () => {
    const known = new Set(Object.keys(flatten(LOCALES.es!)))
    const used = new Set<string>()

    for (const file of sourceFiles(resolve(process.cwd(), 'src/modules/asistencia'))) {
      for (const match of readFileSync(file, 'utf-8')
        // Identificadores que no son claves de traducción: `table-id` y el `id` de la entrada de menú.
        .replace(/table-id="[^"]*"/g, '')
        .replace(/id: 'asistencia\.[A-Za-z]+'/g, '')
        // Códigos de permiso (`asistencia.leer`…), no claves de traducción.
        .replace(/['"`]asistencia\.(leer|crear|actualizar|eliminar|aprobar)['"`]/g, '')
        .matchAll(/['"`](asistencia\.[A-Za-z0-9_.]+)['"`]/g)) {
        used.add(match[1]!)
      }
    }

    // Un prefijo de grupo (`asistencia.basis` + código) es legítimo; lo que no puede ser es una clave que no existe.
    const isGroup = (key: string) => [...known].some((candidate) => candidate.startsWith(`${key}.`))

    expect([...used].filter((key) => !known.has(key) && !isGroup(key))).toEqual([])
  })
})
