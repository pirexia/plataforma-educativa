import type { Paginated } from '../types'

/** `ADR-038 §4`: el máximo por página es 100; los catálogos de un curso caben en muy pocas. */
export async function allPages<T>(fetcher: (page: number) => Promise<Paginated<T>>): Promise<T[]> {
  const first = await fetcher(1)
  const items = [...first.data]

  for (let page = 2; page <= first.meta.last_page; page++) {
    items.push(...(await fetcher(page)).data)
  }

  return items
}
