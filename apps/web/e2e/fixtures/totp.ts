import { createHmac } from 'node:crypto'

/**
 * TOTP de RFC 6238 (HMAC-SHA1, paso de 30 s) con `node:crypto`, sin dependencia nueva, para el E2E real de MFA
 * (`CA-E2ECI-33`, `docs/proceso/e2e-real-ci.md §9.8`). Probado con los vectores de la RFC en `scripts/e2e-totp.spec.ts`.
 */
export const TOTP_PERIOD_SECONDS = 30

const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'

/** Decodifica base32 (RFC 4648, sin relleno obligatorio), el formato del secreto que entrega la API. */
export function base32Decode(input: string): Buffer {
  const clean = input.replace(/=+$/, '').replace(/\s+/g, '').toUpperCase()
  let bits = 0
  let value = 0
  const bytes: number[] = []

  for (const char of clean) {
    const index = BASE32.indexOf(char)

    if (index < 0) {
      throw new Error(`Carácter base32 no válido: ${char}`)
    }
    value = (value << 5) | index
    bits += 5
    if (bits >= 8) {
      bytes.push((value >>> (bits - 8)) & 0xff)
      bits -= 8
    }
  }

  return Buffer.from(bytes)
}

/** Paso de tiempo (contador) de un instante, en milisegundos Unix. */
export function totpStep(atMs: number): number {
  return Math.floor(atMs / 1000 / TOTP_PERIOD_SECONDS)
}

/** HOTP de RFC 4226 para una clave binaria y un contador. */
export function hotp(key: Buffer, counter: number, digits = 6): string {
  const message = Buffer.alloc(8)

  message.writeBigUInt64BE(BigInt(counter))
  const hmac = createHmac('sha1', key).update(message).digest()
  const offset = hmac[hmac.length - 1] & 0x0f
  const binary = hmac.readUInt32BE(offset) & 0x7fffffff

  return String(binary % 10 ** digits).padStart(digits, '0')
}

/** Código TOTP de un secreto base32 para un paso de tiempo dado. */
export function totpCodeForStep(secretBase32: string, step: number, digits = 6): string {
  return hotp(base32Decode(secretBase32), step, digits)
}
