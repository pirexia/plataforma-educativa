/**
 * `funcional.md §13.7.2` punto 12: tras crear se abre el informe nuevo con la respuesta recibida. Vive solo en memoria y se
 * consume una vez: nunca en la dirección, el historial ni el almacenamiento del navegador.
 */
import type { PublicId, Report } from '../types'

let pending: Report | null = null

export function handOffReport(report: Report): void {
  pending = report
}

export function takeReport(publicId: PublicId): Report | null {
  const report = pending

  pending = null

  return report?.public_id === publicId ? report : null
}
