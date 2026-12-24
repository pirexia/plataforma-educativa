/** Cadena de consulta de la API: listas separadas por comas; vacíos fuera (`ADR-038 §5.2`). */
export function query(params: object): string {
  const search = new URLSearchParams()

  for (const [key, value] of Object.entries(params)) {
    if (Array.isArray(value)) {
      if (value.length > 0) search.set(key, value.join(','))
    } else if (value !== undefined && value !== '') {
      search.set(key, String(value))
    }
  }

  const text = search.toString()

  return text ? `?${text}` : ''
}
