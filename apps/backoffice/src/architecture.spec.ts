/**
 * `CA-BOUI-002` (`REQ-BO-007`), `ADR-096`: ningún fichero de `apps/backoffice` importa de `apps/web`, y solo `src/data-table`
 * importa TanStack. Cada regla lleva un caso que demuestra que sabe fallar.
 */
import { readdirSync, readFileSync } from 'node:fs'
import { dirname, relative, resolve, sep } from 'node:path'
import { describe, expect, it } from 'vitest'

const APP_ROOT = process.cwd()
const WEB_ROOT = resolve(APP_ROOT, '../web')
const SOURCE = /\.(?:[cm]?[jt]s|tsx|vue|css)$/
const SKIPPED = new Set(['node_modules', 'dist', 'coverage', 'test-results', 'playwright-report'])

function sourceFiles(directory: string): string[] {
  return readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
    const path = resolve(directory, entry.name)

    if (entry.isDirectory()) {
      return SKIPPED.has(entry.name) ? [] : sourceFiles(path)
    }

    return SOURCE.test(entry.name) ? [path] : []
  })
}

function specifiers(source: string): string[] {
  const pattern =
    /(?:\bfrom\s*|\bimport\s*\(\s*|\bimport\s+|@import\s+|\brequire\s*\(\s*)['"]([^'"]+)['"]/g

  return [...source.matchAll(pattern)].map((match) => match[1]!)
}

function importsWeb(file: string, specifier: string): boolean {
  if (specifier.startsWith('.') || specifier.startsWith('/')) {
    const target = resolve(dirname(file), specifier)

    return target === WEB_ROOT || target.startsWith(WEB_ROOT + sep)
  }

  return (
    /(^|\/)apps\/web(\/|$)/.test(specifier) || specifier === 'web' || specifier.startsWith('web/')
  )
}

function importsTanStack(file: string, specifier: string): boolean {
  const insideDataTable = relative(resolve(APP_ROOT, 'src/data-table'), file).startsWith('..')

  return specifier.startsWith('@tanstack/') && insideDataTable
}

function violations(rule: (file: string, specifier: string) => boolean): string[] {
  return sourceFiles(APP_ROOT)
    .filter((file) => file !== resolve(APP_ROOT, 'src/architecture.spec.ts'))
    .flatMap((file) =>
      specifiers(readFileSync(file, 'utf-8'))
        .filter((specifier) => rule(file, specifier))
        .map((specifier) => `${relative(APP_ROOT, file)} -> ${specifier}`),
    )
}

describe('arquitectura del backoffice', () => {
  it('nada importa de apps/web', () => {
    expect(violations(importsWeb)).toEqual([])
  })

  it('solo data-table importa TanStack', () => {
    expect(violations(importsTanStack)).toEqual([])
  })

  // La segunda mitad de `CA-BOUI-002` (el `dist` sin ficheros del de `apps/web`) se garantiza por construcción: la imagen solo
  // copia `apps/backoffice` y la configuración de nginx. No se comparan los dos `dist` (el CI no construye ambos en el mismo job).
  it('la imagen de producción no copia nada de apps/web', () => {
    const containerfile = readFileSync(
      resolve(APP_ROOT, '../../infra/containers/backoffice/Containerfile'),
      'utf-8',
    )
    const copies = containerfile.split('\n').filter((line) => /^(COPY|ADD) /.test(line))

    expect(copies.length).toBeGreaterThan(0)
    expect(copies.filter((line) => /apps\/web|COPY \. /.test(line))).toEqual([])
  })

  it('las reglas detectan la infracción', () => {
    const file = resolve(APP_ROOT, 'src/views/X.vue')

    expect(importsWeb(file, '../../../web/src/lib/utils')).toBe(true)
    expect(importsWeb(file, '../lib/utils')).toBe(false)
    expect(importsTanStack(file, '@tanstack/vue-table')).toBe(true)
    expect(specifiers("import { a } from '../x'\nawait import('./y')")).toEqual(['../x', './y'])
  })
})
