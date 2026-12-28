/** Fecha civil `AAAA-MM-DD` con el idioma activo, sin pasar por UTC (que la desplazaría un día). */
import { i18n } from '@/i18n'

export function formatCivilDate(value: string): string {
  const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(value)

  if (!match) return value

  const [, year, month, day] = match

  return new Intl.DateTimeFormat(i18n.global.locale.value, { dateStyle: 'medium' }).format(
    new Date(Number(year), Number(month) - 1, Number(day)),
  )
}
