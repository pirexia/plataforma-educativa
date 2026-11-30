import { describe, expect, it } from 'vitest'
import { base32Decode, hotp, totpCodeForStep, totpStep } from '../e2e/fixtures/totp'

// Helper TOTP del E2E real de MFA (CA-E2ECI-33). Vectores de RFC 6238 (apéndice B, SHA-1) y de RFC 4226 (apéndice D).
const RFC_KEY = Buffer.from('12345678901234567890', 'ascii')
const RFC_KEY_BASE32 = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'

describe('fixtures/totp (CA-E2ECI-33)', () => {
  it('base32Decode devuelve la clave ASCII de la RFC', () => {
    expect(base32Decode(RFC_KEY_BASE32).equals(RFC_KEY)).toBe(true)
    expect(base32Decode(RFC_KEY_BASE32.toLowerCase()).equals(RFC_KEY)).toBe(true)
  })

  it('vectores de RFC 6238 con 8 dígitos (T = 59, 1111111109, 1234567890)', () => {
    expect(hotp(RFC_KEY, totpStep(59_000), 8)).toBe('94287082')
    expect(hotp(RFC_KEY, totpStep(1_111_111_109_000), 8)).toBe('07081804')
    expect(hotp(RFC_KEY, totpStep(1_234_567_890_000), 8)).toBe('89005924')
  })

  it('con 6 dígitos son los 6 últimos del vector de 8 (T = 59 ⇒ 287082)', () => {
    expect(totpCodeForStep(RFC_KEY_BASE32, totpStep(59_000))).toBe('287082')
  })

  it('vectores de RFC 4226 (contadores 0 y 1)', () => {
    expect(hotp(RFC_KEY, 0)).toBe('755224')
    expect(hotp(RFC_KEY, 1)).toBe('287082')
  })

  it('totpStep cambia cada 30 s', () => {
    expect(totpStep(29_999)).toBe(0)
    expect(totpStep(30_000)).toBe(1)
  })
})
