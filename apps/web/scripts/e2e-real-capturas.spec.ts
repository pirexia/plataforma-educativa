/**
 * Capturas visuales del E2E real (E2E-CI-e, docs/proceso/e2e-real-ci.md §9.13): comprobación del directorio de capturas
 * (CA-E2ECI-52) y ausencia de comparación automática de imágenes (CA-E2ECI-59).
 */
import { spawnSync } from 'node:child_process'
import { mkdtempSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join, resolve } from 'node:path'
import { afterEach, describe, expect, it } from 'vitest'
import { MAX_BYTES, evaluar } from './e2e-real-capturas-verificar.mjs'

const manifiesto = JSON.parse(
  readFileSync(resolve(__dirname, '../e2e/e2e-real-capturas-manifiesto.json'), 'utf8'),
)

function png(ancho: number, alto: number, relleno = 0): Buffer {
  const cab = Buffer.alloc(24)
  Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]).copy(cab)
  cab.writeUInt32BE(13, 8)
  cab.write('IHDR', 12, 'latin1')
  cab.writeUInt32BE(ancho, 16)
  cab.writeUInt32BE(alto, 20)

  return Buffer.concat([cab, Buffer.alloc(relleno)])
}

const dirs: string[] = []
function directorio(): string {
  const d = mkdtempSync(join(tmpdir(), 'capturas-'))
  dirs.push(d)
  for (const c of manifiesto.capturas) writeFileSync(join(d, c.fichero), png(1440, 900, 100))
  writeFileSync(join(d, 'e2e-real-capturas-manifiesto.json'), JSON.stringify(manifiesto))

  return d
}
afterEach(() => {
  for (const d of dirs.splice(0)) rmSync(d, { recursive: true, force: true })
})

describe('manifiesto de capturas (CA-E2ECI-51)', () => {
  it('lista 7 pantallas x 2 temas = 14 ficheros distintos de 1440 x 900', () => {
    expect(manifiesto.capturas).toHaveLength(14)
    expect(new Set(manifiesto.capturas.map((c: { fichero: string }) => c.fichero)).size).toBe(14)
    expect(manifiesto.viewport).toEqual({ ancho: 1440, alto: 900 })
  })
})

describe('comprobación de las capturas (CA-E2ECI-52)', () => {
  it('un directorio completo es válido', () => {
    expect(evaluar(directorio(), manifiesto).problemas).toEqual([])
  })

  it('fichero ausente', () => {
    const d = directorio()
    rmSync(join(d, manifiesto.capturas[0].fichero))
    expect(evaluar(d, manifiesto).problemas).toEqual([
      `falta la captura «${manifiesto.capturas[0].fichero}»`,
    ])
  })

  it('fichero extra', () => {
    const d = directorio()
    writeFileSync(join(d, 'trace.zip'), 'x')
    expect(evaluar(d, manifiesto).problemas).toEqual(['sobra el fichero «trace.zip»'])
  })

  it('fichero de 0 bytes', () => {
    const d = directorio()
    writeFileSync(join(d, manifiesto.capturas[3].fichero), '')
    expect(evaluar(d, manifiesto).problemas[0]).toContain('está vacío')
  })

  it('fichero que no es PNG', () => {
    const d = directorio()
    writeFileSync(join(d, manifiesto.capturas[3].fichero), Buffer.alloc(64, 1))
    expect(evaluar(d, manifiesto).problemas[0]).toContain('no es un PNG')
  })

  it('dimensiones distintas', () => {
    const d = directorio()
    writeFileSync(join(d, manifiesto.capturas[5].fichero), png(1440, 1800))
    expect(evaluar(d, manifiesto).problemas[0]).toContain('mide 1440x1800')
  })

  it('exceso de tamaño', () => {
    const d = directorio()
    writeFileSync(join(d, manifiesto.capturas[0].fichero), png(1440, 900, MAX_BYTES))
    expect(evaluar(d, manifiesto).problemas.join('|')).toContain('suman')
  })

  it('directorio inexistente', () => {
    expect(evaluar('/no/existe', manifiesto).problemas[0]).toContain('no existe')
  })

  it('el guion sale con 1 ante un problema y con 0 ante un directorio válido', () => {
    const script = resolve(__dirname, 'e2e-real-capturas-verificar.mjs')
    const ruta = resolve(__dirname, '../e2e/e2e-real-capturas-manifiesto.json')
    const ok = spawnSync('node', [script, directorio(), ruta], { encoding: 'utf8' })
    expect(ok.status).toBe(0)
    const d = directorio()
    rmSync(join(d, manifiesto.capturas[0].fichero))
    const ko = spawnSync('node', [script, d, ruta], { encoding: 'utf8' })
    expect(ko.status).toBe(1)
    expect(ko.stderr).toContain('falta la captura')
  })
})

describe('sin comparación automática de imágenes (CA-E2ECI-59)', () => {
  const prohibido = /\b(toHaveScreenshot|toMatchSnapshot)\b/

  it('el detector sabe fallar (caso fijo)', () => {
    expect(prohibido.test('await expect(page).toHaveScreenshot()')).toBe(true)
    expect(prohibido.test('expect(x).toMatchSnapshot()')).toBe(true)
  })

  it('ningún spec de apps/web/e2e los usa', () => {
    const raiz = resolve(__dirname, '../e2e')
    const usan = readdirSync(raiz)
      .filter((f) => f.endsWith('.ts'))
      .filter((f) =>
        prohibido.test(readFileSync(join(raiz, f), 'utf8').replace(/\/\*[\s\S]*?\*\//g, '')),
      )
    expect(usan).toEqual([])
  })
})
