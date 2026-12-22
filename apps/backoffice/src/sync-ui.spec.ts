// @vitest-environment node
/**
 * `CA-BOUI-016` (`REQ-BO-007`), tabla «Verificación» de `ADR-096`: cada caso de rotura hace fallar `sync-ui.mjs --check`. El
 * guion resuelve las rutas desde su propia ubicación, así que se ejecuta sobre un árbol temporal `apps/{web,backoffice}`.
 */
import { spawnSync } from 'node:child_process'
import { createHash } from 'node:crypto'
import {
  appendFileSync,
  cpSync,
  existsSync,
  mkdirSync,
  mkdtempSync,
  readFileSync,
  renameSync,
  rmSync,
  writeFileSync,
} from 'node:fs'
import { tmpdir } from 'node:os'
import { dirname, join, resolve } from 'node:path'
import { afterEach, beforeEach, describe, expect, it } from 'vitest'

const APPS = resolve(process.cwd(), '..')
const BUTTON = 'src/components/ui/button/Button.vue'
const COPIED = [
  'src/components/ui',
  'src/data-table',
  'src/design-system',
  'src/style.css',
  'src/lib/utils.ts',
  'src/layouts/errorState.ts',
  'src/layouts/components',
  'src/i18n/locales',
  'components.json',
  '.prettierrc.json',
  'package.json',
]

let root: string

const web = (path: string) => join(root, 'web', path)
const backoffice = (path: string) => join(root, 'backoffice', path)
const script = () => backoffice('scripts/sync-ui.mjs')

function run(...args: string[]): { status: number | null; output: string } {
  const result = spawnSync(process.execPath, [script(), ...args], { encoding: 'utf-8' })

  return { status: result.status, output: result.stdout + result.stderr }
}

type Json = Record<string, Record<string, unknown>>

function editJson(path: string, edit: (value: Json) => void): void {
  const value = JSON.parse(readFileSync(path, 'utf-8'))

  edit(value)
  writeFileSync(path, JSON.stringify(value))
}

beforeEach(() => {
  root = mkdtempSync(join(tmpdir(), 'sync-ui-'))

  for (const app of ['web', 'backoffice']) {
    for (const path of COPIED) {
      const to = join(root, app, path)

      mkdirSync(dirname(to), { recursive: true })
      // Los `layouts/components` de web que no se copian no molestan: el guion solo mira su lista cerrada.
      if (existsSync(join(APPS, app, path))) {
        cpSync(join(APPS, app, path), to, { recursive: true })
      }
    }
  }

  mkdirSync(dirname(script()), { recursive: true })
  cpSync(join(APPS, 'backoffice/scripts/sync-ui.mjs'), script())
})

afterEach(() => {
  rmSync(root, { recursive: true, force: true })
})

describe('CA-BOUI-016: sync-ui --check', () => {
  it('el árbol real no tiene deriva', () => {
    expect(run('--check')).toMatchObject({ status: 0 })
  })

  it.each<[string, () => void, string]>([
    ['cambia el origen sin sincronizar', () => appendFileSync(web(BUTTON), '\n'), BUTTON],
    ['se edita la copia', () => appendFileSync(backoffice(BUTTON), '\n'), BUTTON],
    ['se borra un fichero de la copia', () => rmSync(backoffice(BUTTON)), BUTTON],
    [
      'se añade un fichero a la copia',
      () => writeFileSync(backoffice('src/components/ui/button/Extra.vue'), ''),
      'sobrante: src/components/ui/button/Extra.vue',
    ],
    [
      'falta una clave dataTable en de.json',
      () =>
        editJson(backoffice('src/i18n/locales/de.json'), (json) => {
          delete json.dataTable![Object.keys(json.dataTable!)[0]!]
        }),
      'textos distintos: dataTable en src/i18n/locales/de.json',
    ],
    [
      'reka-ui sube solo en una aplicación',
      () =>
        editJson(web('package.json'), (json) => {
          json.dependencies!['reka-ui'] = '^99.0.0'
        }),
      'versión de reka-ui',
    ],
    [
      'cambia el origen de una excepción registrada',
      () => {
        const hash = createHash('sha256')
          .update(readFileSync(web(BUTTON)))
          .digest('hex')
        const source = readFileSync(script(), 'utf-8')
        const registered = source.replace(
          'const EXCEPTIONS = []',
          `const EXCEPTIONS = [{ path: '${BUTTON}', reason: 'prueba', sourceSha256: '${hash}' }]`,
        )

        expect(registered).not.toBe(source)
        writeFileSync(script(), registered)
        expect(run('--check').status).toBe(0)
        appendFileSync(web(BUTTON), '\n')
      },
      'excepción por revisar',
    ],
    [
      'no está apps/web',
      () => renameSync(join(root, 'web'), join(root, 'ausente')),
      'no se encuentra el origen',
    ],
  ])('falla si %s', (_case, breakIt, message) => {
    breakIt()

    const result = run('--check')

    expect(result.status).toBe(1)
    expect(result.output).toContain(message)
  })
})
