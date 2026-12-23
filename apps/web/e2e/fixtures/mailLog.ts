import { open, stat } from 'node:fs/promises'
import path from 'node:path'

/**
 * Enlaces de correo en el E2E real (`docs/proceso/e2e-real-ci.md §9.8`, `OPEN-E2ECI-16` = A, `CA-E2ECI-35`).
 *
 * Con `MAIL_MAILER=log` y `LOG_STACK=single` (`apps/api/.env.example`; el CI copia ese fichero a `apps/api/.env`) cada correo que
 * envía el `worker` queda en `apps/api/storage/logs/laravel.log`, que el contenedor monta desde el host (`./apps/api:/var/www/html`).
 * El token solo existe en claro en ese correo (en base de datos va con hash, `REQ-AUTH/permisos.md §1`).
 *
 * Formato hallado con un envío real (cada correo es una entrada de registro):
 *
 *     [2026-11-29 20:35:02] local.DEBUG: From: Plataforma de =?utf-8?Q?Gesti=C3=B3n?= Educativa <hello@example.com>
 *     To: <destinatario>
 *     Subject: ...
 *     Content-Transfer-Encoding: quoted-printable
 *
 *     <!DOCTYPE html> ... <a href="https://<slug>.plataforma.test/activar/<token de 64 hex>">...</a>
 *
 * Aunque la cabecera dice `quoted-printable`, el cuerpo que escribe el *mailer* `log` va sin codificar (el enlace queda en una sola
 * línea y con `=` literal). Aun así se deshacen los saltos blandos (`=\r?\n`) y los `=XX`, por si Symfony cambia el volcado.
 *
 * El fichero puede pesar varios GB en un equipo de desarrollo: NUNCA se lee entero. Se anota el tamaño antes de disparar el envío
 * (`mailLogMark`) y solo se lee lo escrito después (con un tope de cola de 2 MB).
 */
const MAIL_LOG =
  process.env.E2E_MAIL_LOG ?? path.resolve(process.cwd(), '../api/storage/logs/laravel.log')
const MAX_READ_BYTES = 2 * 1024 * 1024

export type MailLinkRoute = 'activar' | 'restablecer' | 'desbloquear'

/** Tamaño actual del registro (0 si aún no existe): lo escrito a partir de aquí es lo que el envío produce. */
export async function mailLogMark(): Promise<number> {
  try {
    return (await stat(MAIL_LOG)).size
  } catch {
    return 0
  }
}

async function readSince(mark: number): Promise<string> {
  let size: number

  try {
    size = (await stat(MAIL_LOG)).size
  } catch {
    return ''
  }

  // Si el fichero se rotó o truncó (tamaño menor que la marca), se lee desde el principio.
  const start = Math.max(size < mark ? 0 : mark, size - MAX_READ_BYTES)
  const length = size - start

  if (length <= 0) {
    return ''
  }

  const handle = await open(MAIL_LOG, 'r')

  try {
    const buffer = Buffer.alloc(length)
    const { bytesRead } = await handle.read(buffer, 0, length, start)

    return buffer.subarray(0, bytesRead).toString('utf8')
  } finally {
    await handle.close()
  }
}

function decodeQuotedPrintable(text: string): string {
  return text
    .replace(/=\r?\n/g, '')
    .replace(/=([0-9A-F]{2})/g, (_, hex: string) => String.fromCharCode(parseInt(hex, 16)))
}

function entriesFor(log: string, to: string): string[] {
  const recipient = new RegExp(
    `^To:(?:[^\\n]*[<\\s,])?${to.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}(?:[>\\s,]|$)`,
    'im',
  )

  return log
    .split(/^(?=\[\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\] )/m)
    .filter((entry) => recipient.test(entry))
}

/** Correos enviados a `to` desde `mark`, en orden de envío, tal como los escribe el *mailer* `log`. */
export async function mailsSince(mark: number, to: string): Promise<string[]> {
  return entriesFor(await readSince(mark), to).map(decodeQuotedPrintable)
}

/** Espera a que haya al menos `count` correos para `to` desde `mark`. */
export async function waitForMails(
  mark: number,
  to: string,
  count: number,
  timeoutMs = 60_000,
): Promise<string[]> {
  const deadline = Date.now() + timeoutMs

  while (Date.now() < deadline) {
    const found = await mailsSince(mark, to)

    if (found.length >= count) {
      return found
    }

    await new Promise((resolve) => setTimeout(resolve, 500))
  }

  throw new Error(
    `No llegaron ${count} correos a ${to} en ${timeoutMs} ms (${MAIL_LOG}): ¿el worker procesa las colas notify* y el mailer es «log»?`,
  )
}

/** Ruta del enlace (`/activar/<token>`…) del último correo para `to` escrito después de `mark`, o `null` si aún no ha llegado. */
export function findMailLink(log: string, to: string, route: MailLinkRoute): string | null {
  const link = new RegExp(`https?://[^\\s"'<>]+(/${route}/[A-Za-z0-9_-]+)`)

  for (const entry of entriesFor(log, to).reverse()) {
    const match = link.exec(decodeQuotedPrintable(entry))

    if (match !== null) {
      return match[1]
    }
  }

  return null
}

/**
 * Espera (con tiempo límite) al correo que el `worker` envía a `to` con un enlace de `route` y devuelve su ruta (`/route/<token>`),
 * sin el origen: el spec navega con `baseURL` (`E2E_BASE_URL`), no al `https://<slug>.plataforma.test` del correo.
 */
export async function waitForMailLink(
  mark: number,
  to: string,
  route: MailLinkRoute,
  timeoutMs = 60_000,
): Promise<string> {
  const deadline = Date.now() + timeoutMs

  while (Date.now() < deadline) {
    const found = findMailLink(await readSince(mark), to, route)

    if (found !== null) {
      return found
    }

    await new Promise((resolve) => setTimeout(resolve, 500))
  }

  throw new Error(
    `No llegó al registro de correo (${MAIL_LOG}) ningún enlace /${route}/… para ${to} en ${timeoutMs} ms: ¿el worker procesa las colas auth-mail y core-mail y el mailer es «log»?`,
  )
}
