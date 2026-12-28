/**
 * #677: sirve `dist/` con la CSP **real** de `infra/containers/web/nginx.conf` (única fuente) y recoge las infracciones que el
 * navegador informa, para que `playwright.csp.config.ts` ejecute los E2E simulados contra el bundle de producción. Solo
 * pruebas: en el despliegue sirve nginx.
 */
import { readFileSync, existsSync, statSync } from 'node:fs'
import { createServer } from 'node:http'
import { extname, join, normalize, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = fileURLToPath(new URL('..', import.meta.url))
const dist = resolve(root, 'dist')
const conf = readFileSync(resolve(root, '../../infra/containers/web/nginx.conf'), 'utf8')
const match = /add_header Content-Security-Policy "([^"]+)" always;/.exec(conf)
if (!match) throw new Error('No se encuentra la CSP en infra/containers/web/nginx.conf')
const csp = `${match[1].replace('${WEB_CSP_IMG_ORIGINS}', 'https:')}; report-uri /__csp-reports`

const types = {
  '.html': 'text/html; charset=utf-8',
  '.js': 'text/javascript',
  '.css': 'text/css',
  '.svg': 'image/svg+xml',
  '.woff2': 'font/woff2',
}
const reports = []

createServer((req, res) => {
  const path = new URL(req.url, 'http://x').pathname

  if (path === '/__csp-reports') {
    if (req.method !== 'POST') {
      res.writeHead(200, { 'Content-Type': 'application/json' }).end(JSON.stringify(reports))
      return
    }
    let body = ''
    req.on('data', (chunk) => (body += chunk))
    req.on('end', () => {
      reports.push(JSON.parse(body)['csp-report'])
      res.writeHead(204).end()
    })
    return
  }

  // Lo que un test no simule no existe aquí.
  if (path.startsWith('/api/')) {
    res.writeHead(404, { 'Content-Type': 'application/json' }).end('{}')
    return
  }

  let file = join(dist, normalize(path))
  if (!file.startsWith(dist) || !existsSync(file) || !statSync(file).isFile()) {
    file = join(dist, 'index.html')
  }
  res
    .writeHead(200, {
      'Content-Type': types[extname(file)] ?? 'application/octet-stream',
      'Content-Security-Policy': csp,
    })
    .end(readFileSync(file))
}).listen(5173, '127.0.0.1')
