// Borde del E2E real (REQ-BO-007, interfaz.md §5.1): hace en el E2E lo que Traefik hace en los servidores (T-2/T-3 de §2.3):
// `/api/*` del host de plataforma va a la API y todo lo demás al contenedor de estáticos de producción, con el mismo origen. Así
// los E2E ejercitan la imagen construida, con su CSP real. Solo para pruebas: no viaja en ninguna imagen. Sin dependencias.
import { createServer, request } from 'node:http'

const PORT = Number(process.env.E2E_EDGE_PORT ?? 5174)
const api = new URL(process.env.E2E_API_URL ?? 'http://127.0.0.1:8000')
const spa = new URL(process.env.E2E_SPA_URL ?? 'http://127.0.0.1:18081')

createServer((incoming, outgoing) => {
  const target = incoming.url.startsWith('/api/') ? api : spa
  const upstream = request(
    {
      hostname: target.hostname,
      port: target.port,
      path: incoming.url,
      method: incoming.method,
      headers: incoming.headers,
    },
    (response) => {
      outgoing.writeHead(response.statusCode, response.headers)
      response.pipe(outgoing)
    },
  )

  upstream.on('error', () => {
    outgoing.writeHead(502)
    outgoing.end()
  })
  incoming.pipe(upstream)
}).listen(PORT, '127.0.0.1')
