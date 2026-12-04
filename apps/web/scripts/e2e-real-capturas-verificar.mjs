// Comprobación de las capturas visuales del job `resto` (docs/proceso/e2e-real-ci.md §9.13, CA-E2ECI-52).
// Uso: node scripts/e2e-real-capturas-verificar.mjs <directorio de capturas> [manifiesto.json]
// Sale con 1 si falta algún fichero del manifiesto, sobra alguno (salvo el propio manifiesto, que viaja en el artefacto),
// alguno está vacío o no es un PNG de las dimensiones del manifiesto (cabecera IHDR), o la suma supera 10 MB.
import { readFileSync, readdirSync, statSync } from 'node:fs'
import { basename, join, resolve } from 'node:path'
import { pathToFileURL } from 'node:url'

export const MAX_BYTES = 10 * 1024 * 1024
const FIRMA_PNG = Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a])
export const NOMBRE_MANIFIESTO = 'e2e-real-capturas-manifiesto.json'

export function evaluar(directorio, manifiesto) {
  const problemas = []
  const { ancho, alto } = manifiesto.viewport
  const esperados = manifiesto.capturas.map((c) => c.fichero)
  let presentes
  try {
    presentes = readdirSync(directorio)
  } catch {
    return { problemas: [`no existe el directorio de capturas «${directorio}»`], total: 0 }
  }
  let total = 0
  for (const f of esperados) {
    if (!presentes.includes(f)) problemas.push(`falta la captura «${f}»`)
  }
  for (const f of presentes) {
    if (!esperados.includes(f) && f !== NOMBRE_MANIFIESTO) problemas.push(`sobra el fichero «${f}»`)
  }
  for (const f of esperados.filter((x) => presentes.includes(x))) {
    const ruta = join(directorio, f)
    const bytes = statSync(ruta).size
    total += bytes
    if (bytes === 0) {
      problemas.push(`«${f}» está vacío`)
      continue
    }
    const cab = readFileSync(ruta).subarray(0, 24)
    if (
      cab.length < 24 ||
      !cab.subarray(0, 8).equals(FIRMA_PNG) ||
      cab.toString('latin1', 12, 16) !== 'IHDR'
    ) {
      problemas.push(`«${f}» no es un PNG`)
      continue
    }
    const w = cab.readUInt32BE(16)
    const h = cab.readUInt32BE(20)
    if (w !== ancho || h !== alto)
      problemas.push(`«${f}» mide ${w}x${h} y se esperaba ${ancho}x${alto}`)
  }
  for (const f of presentes) {
    if (f === NOMBRE_MANIFIESTO) total += statSync(join(directorio, f)).size
  }
  if (total > MAX_BYTES) problemas.push(`las capturas suman ${total} bytes (máximo ${MAX_BYTES})`)

  return { problemas, total }
}

const [, , directorio, rutaManifiesto = 'e2e/e2e-real-capturas-manifiesto.json'] = process.argv
if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href && directorio) {
  let manifiesto
  try {
    manifiesto = JSON.parse(readFileSync(resolve(rutaManifiesto), 'utf8'))
  } catch (error) {
    console.error(
      `No se pudo leer el manifiesto: ${error instanceof Error ? error.message : error}`,
    )
    process.exit(1)
  }
  const r = evaluar(directorio, manifiesto)
  if (r.problemas.length > 0) {
    console.error(`Capturas visuales INCOMPLETAS (${basename(directorio)})`)
    for (const p of r.problemas) console.error(`- ${p}`)
    process.exit(1)
  }
  console.log(
    `Capturas visuales completas (${manifiesto.capturas.length} ficheros, ${r.total} bytes)`,
  )
}
