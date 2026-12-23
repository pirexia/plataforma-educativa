/** Catálogos de apoyo (etapas, asignaturas, grupos…): la API pagina a 100 como máximo. */
import type { Paginated } from '../types'

export async function allPages<T>(fetch: (page: number) => Promise<Paginated<T>>): Promise<T[]> {
  const first = await fetch(1)
  const rows = [...first.data]

  for (let page = 2; page <= first.meta.last_page; page++) {
    rows.push(...(await fetch(page)).data)
  }

  return rows
}
