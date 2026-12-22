/** Solo rutas internas de la propia SPA: nunca un destino externo tomado de la URL. */
export function safeRedirect(value: unknown): string {
  return typeof value === 'string' && /^\/(?![/\\])/.test(value) ? value : '/'
}
