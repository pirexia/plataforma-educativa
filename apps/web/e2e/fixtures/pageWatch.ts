import type { Page } from '@playwright/test'

/** Errores de consola y peticiones a hosts que no son de la plataforma de pruebas. */
/** El token de un enlace de acceso no se imprime en el log del CI (#1144). */
const redact = (text: string): string =>
  text.replace(/\/(activar|restablecer|desbloquear)\/[^/\s?]+/g, '/$1/***')

export function watchPage(page: Page): { errors: string[]; external: string[] } {
  const seen = { errors: [] as string[], external: [] as string[] }

  page.on('console', (message) => {
    if (message.type() === 'error')
      seen.errors.push(redact(`${message.text()} ${message.location().url}`))
  })
  page.on('pageerror', (error) => seen.errors.push(redact(error.message)))
  page.on('request', (request) => {
    const url = new URL(request.url())
    const own = /(^|\.)plataforma\.test$|^localhost$|^127\.0\.0\.1$/.test(url.hostname)

    if (url.protocol.startsWith('http') && !own) seen.external.push(redact(request.url()))
  })

  return seen
}
