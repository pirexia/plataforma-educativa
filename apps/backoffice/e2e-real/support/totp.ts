/**
 * TOTP (RFC 6238, HMAC-SHA1, 6 dígitos, paso de 30 s) sobre los secretos sintéticos de la semilla, sin dependencia nueva
 * (`interfaz.md §5.1`). La plataforma no admite reutilizar un paso: `nextCode()` espera al siguiente si ya se usó.
 */
import { createHash, createHmac } from 'node:crypto'
import { existsSync, readFileSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'

const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'
const STEP_MS = 30_000

function base32(secret: string): Buffer {
  const bits = [...secret.replace(/=+$/, '').toUpperCase()]
    .map((char) => ALPHABET.indexOf(char).toString(2).padStart(5, '0'))
    .join('')

  return Buffer.from((bits.match(/.{8}/g) ?? []).map((byte) => parseInt(byte, 2)))
}

export function codeForStep(secret: string, step: number): string {
  const counter = Buffer.alloc(8)

  counter.writeBigUInt64BE(BigInt(step))

  const digest = createHmac('sha1', base32(secret)).update(counter).digest()
  const offset = digest[digest.length - 1]! & 0xf

  return String((digest.readUInt32BE(offset) & 0x7fffffff) % 1_000_000).padStart(6, '0')
}

/** El último paso usado se guarda en disco: sobrevive a que Playwright reinicie el worker tras un fallo. */
export async function nextCode(secret: string): Promise<string> {
  const file = join(tmpdir(), `bo-totp-${createHash('sha256').update(secret).digest('hex')}`)
  const last = existsSync(file) ? Number(readFileSync(file, 'utf8')) : 0
  let step = Math.floor(Date.now() / STEP_MS)

  while (step <= last) {
    await new Promise((resolve) => setTimeout(resolve, STEP_MS - (Date.now() % STEP_MS) + 250))
    step = Math.floor(Date.now() / STEP_MS)
  }

  writeFileSync(file, String(step))

  return codeForStep(secret, step)
}
