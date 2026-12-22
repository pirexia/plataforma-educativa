#!/usr/bin/env node
/**
 * `ADR-096` §Decisión 2-5 (`REQ-BO-007`, `CA-BOUI-016`): copia verificada del código de interfaz compartido. La fuente única es
 * `apps/web`; las copias de `apps/backoffice` no se editan a mano.
 *
 *   node scripts/sync-ui.mjs           copia
 *   node scripts/sync-ui.mjs --check   falla y lista las diferencias
 *
 * Sin dependencias. Si no encuentra el origen, falla: nunca se salta.
 */
import { createHash } from 'node:crypto'
import {
  existsSync,
  mkdirSync,
  readdirSync,
  readFileSync,
  rmSync,
  statSync,
  writeFileSync,
} from 'node:fs'
import { dirname, join, relative } from 'node:path'
import { fileURLToPath } from 'node:url'
import { isDeepStrictEqual } from 'node:util'

const target = fileURLToPath(new URL('..', import.meta.url))
const source = fileURLToPath(new URL('../../web/', import.meta.url))

/** Lista cerrada del ADR: misma ruta relativa en las dos aplicaciones, sin los `*.spec.ts`. */
const PATHS = [
  'src/components/ui',
  'src/data-table',
  'src/design-system',
  'src/style.css',
  'src/lib/utils.ts',
  'src/layouts/errorState.ts',
  'src/layouts/components/EmptyState.vue',
  'src/layouts/components/ErrorState.vue',
  'src/layouts/components/LoadingState.vue',
  'components.json',
  '.prettierrc.json',
]

const LOCALES = ['es', 'en', 'de', 'fr']
const BLOCKS = [['dataTable'], ['shell', 'states']]

/**
 * Excepciones (vacía al nacer): `{ path, reason, sourceSha256 }`, con el SHA-256 del origen en el momento de divergir. Si el
 * origen cambia, el control falla hasta que alguien revise la excepción.
 */
const EXCEPTIONS = []

const check = process.argv.includes('--check')
const problems = []

function listFiles(root, path) {
  const absolute = join(root, path)

  if (!existsSync(absolute)) {
    return []
  }

  if (!statSync(absolute).isDirectory()) {
    return [path]
  }

  return readdirSync(absolute).flatMap((name) => listFiles(root, `${path}/${name}`))
}

const sha256 = (buffer) => createHash('sha256').update(buffer).digest('hex')
const readJson = (path) => JSON.parse(readFileSync(path, 'utf-8'))

const missingSources = PATHS.filter((path) => !existsSync(join(source, path)))

if (missingSources.length > 0) {
  console.error(
    `sync-ui: no se encuentra el origen en ${source}:\n  ${missingSources.join('\n  ')}`,
  )
  process.exit(1)
}

// --- Ficheros ---------------------------------------------------------------
const sourceFiles = PATHS.flatMap((path) => listFiles(source, path)).filter(
  (file) => !file.endsWith('.spec.ts'),
)
const targetFiles = PATHS.flatMap((path) => listFiles(target, path))
const excepted = new Map(EXCEPTIONS.map((exception) => [exception.path, exception]))

for (const exception of EXCEPTIONS) {
  if (!exception.reason || !sourceFiles.includes(exception.path)) {
    problems.push(`excepción inválida (sin motivo o sin origen): ${exception.path}`)
  } else if (sha256(readFileSync(join(source, exception.path))) !== exception.sourceSha256) {
    problems.push(`excepción por revisar, el origen ha cambiado: ${exception.path}`)
  }
}

for (const file of sourceFiles) {
  if (excepted.has(file)) {
    continue
  }

  const content = readFileSync(join(source, file))
  const copy = join(target, file)

  if (check) {
    if (!existsSync(copy)) {
      problems.push(`ausente: ${file}`)
    } else if (!content.equals(readFileSync(copy))) {
      problems.push(`distinto: ${file}`)
    }
  } else {
    mkdirSync(dirname(copy), { recursive: true })
    writeFileSync(copy, content)
  }
}

for (const file of targetFiles) {
  if (!sourceFiles.includes(file)) {
    if (check) {
      problems.push(`sobrante: ${file}`)
    } else {
      rmSync(join(target, file))
    }
  }
}

// --- Textos `dataTable` y `shell.states` -------------------------------------
for (const locale of LOCALES) {
  const file = `src/i18n/locales/${locale}.json`
  const from = readJson(join(source, file))
  const to = readJson(join(target, file))

  for (const block of BLOCKS) {
    const last = block.at(-1)
    const original = block.reduce((node, key) => node?.[key], from)

    if (original === undefined) {
      problems.push(`el origen no tiene ${block.join('.')} en ${file}`)
      continue
    }

    if (check) {
      if (
        !isDeepStrictEqual(
          original,
          block.reduce((node, key) => node?.[key], to),
        )
      ) {
        problems.push(`textos distintos: ${block.join('.')} en ${file}`)
      }
    } else {
      const parent = block.slice(0, -1).reduce((node, key) => (node[key] ??= {}), to)
      parent[last] = original
    }
  }

  if (!check) {
    writeFileSync(join(target, file), `${JSON.stringify(to, null, 2)}\n`)
  }
}

// --- Versiones de las dependencias que usan esas rutas ------------------------
function packageName(specifier) {
  const parts = specifier.split('/')

  return specifier.startsWith('@') ? `${parts[0]}/${parts[1]}` : parts[0]
}

const used = new Set()

for (const file of sourceFiles.filter((path) => /\.(?:ts|vue|css)$/.test(path))) {
  const content = readFileSync(join(source, file), 'utf-8')

  for (const match of content.matchAll(
    /(?:\bfrom\s*|\bimport\s*\(\s*|\bimport\s+|@import\s+)['"]((?:@[a-z0-9-]+\/)?[a-z0-9][^'"\s]*)['"]/g,
  )) {
    const specifier = match[1]

    if (
      !specifier.startsWith('.') &&
      !specifier.startsWith('@/') &&
      !specifier.startsWith('node:')
    ) {
      used.add(packageName(specifier))
    }
  }
}

const sourcePackage = readJson(join(source, 'package.json'))
const targetPackage = readJson(join(target, 'package.json'))
const rangeOf = (manifest, name) =>
  manifest.dependencies?.[name] ?? manifest.devDependencies?.[name]

for (const name of [...used].sort()) {
  const expected = rangeOf(sourcePackage, name)
  const actual = rangeOf(targetPackage, name)

  if (expected === undefined) {
    problems.push(`dependencia usada y no declarada en apps/web: ${name}`)
  } else if (actual !== expected) {
    problems.push(
      `versión de ${name}: apps/web «${expected}», apps/backoffice «${actual ?? 'ausente'}»`,
    )
  }
}

if (!isDeepStrictEqual(sourcePackage.overrides ?? {}, targetPackage.overrides ?? {})) {
  problems.push('los `overrides` de package.json no coinciden')
}

if (problems.length > 0) {
  console.error(`sync-ui: ${problems.length} diferencia(s) con apps/web (ADR-096):`)
  console.error(problems.map((problem) => `  ${problem}`).join('\n'))
  console.error(
    '\nLos cambios se hacen en apps/web y se copian con `npm run sync-ui` desde apps/backoffice.',
  )
  process.exit(1)
}

console.log(
  `sync-ui: ${check ? 'sin deriva' : 'copiado'} (${sourceFiles.length} ficheros, ${used.size} dependencias desde ${relative(target, source)}).`,
)
