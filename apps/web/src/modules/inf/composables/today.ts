/** Fecha civil de hoy del dispositivo; la del centro la decide el servidor (`funcional.md §13.6.2` punto 6). */
export function today(): string {
  const now = new Date()
  const pad = (value: number): string => String(value).padStart(2, '0')

  return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`
}
