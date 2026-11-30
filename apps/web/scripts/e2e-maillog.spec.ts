import { describe, expect, it } from 'vitest'
import { findMailLink } from '../e2e/fixtures/mailLog'

/** `CA-E2ECI-35`: el extractor de enlaces del registro de correo (mailer `log`) del E2E real, con entradas sintéticas. */
const TOKEN = 'a'.repeat(64)
const entry = (to: string, body: string): string =>
  `[2026-11-29 20:35:02] local.DEBUG: From: Plataforma <hello@example.com>\nTo: ${to}\nSubject: x\nContent-Transfer-Encoding: quoted-printable\n\n${body}\n  \n`

describe('findMailLink (CA-E2ECI-35)', () => {
  it('extrae la ruta con el token del correo del destinatario y descarta el origen', () => {
    const log = entry(
      'uno@example.com',
      `<a href="https://demo.plataforma.test/activar/${TOKEN}">x</a>`,
    )

    expect(findMailLink(log, 'uno@example.com', 'activar')).toBe(`/activar/${TOKEN}`)
  })

  it('ignora a otros destinatarios y otras rutas, y toma el correo más reciente del destinatario', () => {
    const log =
      entry('otro@example.com', `https://demo.plataforma.test/activar/${'b'.repeat(64)}`) +
      entry('uno@example.com', `https://demo.plataforma.test/restablecer/${'c'.repeat(64)}`) +
      entry('uno@example.com', `https://demo.plataforma.test/restablecer/${'d'.repeat(64)}`)

    expect(findMailLink(log, 'uno@example.com', 'activar')).toBeNull()
    expect(findMailLink(log, 'uno@example.com', 'restablecer')).toBe(
      `/restablecer/${'d'.repeat(64)}`,
    )
  })

  it('deshace los saltos blandos y los =XX de quoted-printable que partan el token', () => {
    const log = entry(
      'uno@example.com',
      `<a href=3D"https://demo.plataforma.test/desbloquear/${TOKEN.slice(0, 20)}=\r\n${TOKEN.slice(20)}">x</a>`,
    )

    expect(findMailLink(log, 'uno@example.com', 'desbloquear')).toBe(`/desbloquear/${TOKEN}`)
  })

  it('no confunde un correo parecido (el destinatario se busca en la cabecera To)', () => {
    const log = entry('xuno@example.com', `https://demo.plataforma.test/activar/${TOKEN}`)

    expect(findMailLink(log, 'uno@example.com', 'activar')).toBeNull()
  })
})
