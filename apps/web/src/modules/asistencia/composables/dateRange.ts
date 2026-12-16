/** Utilidades de fechas civiles `AAAA-MM-DD` de las pantallas de `1.13-b` (sin zona: el servidor valida el curso, `RN-ACAD-189`). */
export function addDays(day: string, n: number): string {
  const date = new Date(`${day}T00:00:00Z`)

  date.setUTCDate(date.getUTCDate() + n)

  return date.toISOString().slice(0, 10)
}

/** Rango por defecto: los últimos 30 días hasta hoy, acotados al curso. */
export function defaultRange(
  today: string,
  yearStart?: string,
  yearEnd?: string,
): [string, string] {
  const to = yearEnd && today > yearEnd ? yearEnd : today
  const from = addDays(to, -29)

  return [yearStart && from < yearStart ? yearStart : from, to]
}

/** Días entre dos fechas civiles, con ambos extremos (`RN-ACAD-184`: máximo 31). */
export function inclusiveDays(from: string, to: string): number {
  return (
    Math.round((Date.parse(`${to}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`)) / 86_400_000) + 1
  )
}
