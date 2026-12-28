import type { Page } from '@playwright/test'

/** Errores de consola y peticiones a hosts que no son de la plataforma de pruebas. */
export function watchPage(page: Page): { errors: string[]; external: string[] } {
  const seen = { errors: [] as string[], external: [] as string[] }

  page.on('console', (message) => {
    if (message.type() === 'error') seen.errors.push(`${message.text()} ${message.location().url}`)
  })
  page.on('pageerror', (error) => seen.errors.push(error.message))
  page.on('request', (request) => {
    const url = new URL(request.url())
    const own = /(^|\.)plataforma\.test$|^localhost$|^127\.0\.0\.1$/.test(url.hostname)

    if (url.protocol.startsWith('http') && !own) seen.external.push(request.url())
  })

  return seen
}
