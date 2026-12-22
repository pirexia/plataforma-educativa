/**
 * `REQ-BO-007`: cabeceras y CSP de la imagen de producción del contenedor de estáticos (`CA-BOUI-003`, `interfaz.md §2.5`) y que
 * el host de plataforma sirve la SPA del backoffice (`CA-BOUI-001`; el enrutado de Traefik entre hosts lo comprueba
 * `infra/test-install-env.sh`). Las peticiones van directas al contenedor, sin el borde del E2E.
 */
import { expect, test } from './support/fixtures'

const SPA = process.env.E2E_SPA_URL ?? 'http://127.0.0.1:18081'

const HEADERS = {
  'content-security-policy':
    "default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'; object-src 'none'",
  'strict-transport-security': 'max-age=31536000',
  'x-content-type-options': 'nosniff',
  'referrer-policy': 'no-referrer',
  'permissions-policy': 'camera=(), microphone=(), geolocation=()',
  'cross-origin-opener-policy': 'same-origin',
}

test('CA-BOUI-001 y CA-BOUI-003 (REQ-BO-007): todas las cabeceras, sin unsafe-inline ni unsafe-eval, en documento y activos', async ({
  request,
  page,
}) => {
  let script = ''

  for (const path of ['/', '/index.html', '/centros', '/activar/abc']) {
    const response = await request.get(`${SPA}${path}`)

    expect(response.status(), path).toBe(200)
    expect(response.headers(), path).toMatchObject({ ...HEADERS, 'cache-control': 'no-store' })
    expect(response.headers()['content-security-policy']).not.toMatch(/unsafe-/)

    const html = await response.text()

    expect(html).toContain('<div id="app"></div>')
    // Ningún guion ni estilo en línea.
    expect(html.match(/<script(?![^>]*\bsrc=)/g)).toBeNull()
    expect(html).not.toMatch(/<style\b|\sstyle=/)
    script = /<script[^>]*\bsrc="([^"]+)"/.exec(html)![1]!
  }

  const asset = await request.get(`${SPA}${script}`)

  expect(asset.headers()).toMatchObject({
    ...HEADERS,
    'cache-control': 'public, max-age=31536000, immutable',
  })

  const missing = await request.get(`${SPA}/assets/no-existe.js`)

  expect(missing.status()).toBe(404)
  expect(missing.headers()).toMatchObject({ ...HEADERS, 'cache-control': 'no-store' })

  // En el host de plataforma, `/` es el backoffice; la escucha de violaciones de CSP vigila el arranque completo.
  await page.goto('/')
  await expect(page).toHaveURL(/\/entrar/)
  await expect(page).toHaveTitle(/Administración de la plataforma/)
})
