/**
 * Utilidades compartidas por los tests de las pantallas de `asistencia` (`1.13-a2` T3). Datos ficticios (`REQ-SEED-005`):
 * nombres inventados, sin datos reales.
 */
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { nextTick, type Component } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import { i18n } from '@/i18n'

const stub = { template: '<div/>' }

export const ROSTER = [
  { enrollment: 'E1', name: 'Ana Ejemplo Ruiz' },
  { enrollment: 'E2', name: 'Luis Ficticio Mora' },
  { enrollment: 'E3', name: 'Marta Prueba Gil' },
]

export function roll(over: Record<string, unknown> = {}) {
  return {
    public_id: 'R1',
    academic_year: { public_id: 'Y1' },
    group: { public_id: 'G1', name: '2A' },
    date: '2026-10-05',
    kind: 'sesion',
    timetable_session: { public_id: 'S1', weekday: 1, starts_at: '08:30', ends_at: '09:25' },
    subject: { public_id: 'M1', code: 'MAT', name: 'Matemáticas' },
    version: 1,
    taken_by: null,
    updated_by: null,
    recorded_at: null,
    created_at: '2026-10-05T08:40:00Z',
    updated_at: '2026-10-05T08:40:00Z',
    marks: [
      {
        public_id: 'K1',
        enrollment: 'E2',
        name: 'Luis Ficticio Mora',
        type: 'falta',
        justified: false,
      },
    ],
    roster: ROSTER,
    ...over,
  }
}

export function entry(over: Record<string, unknown> = {}) {
  return {
    kind: 'sesion',
    group: { public_id: 'G1', name: '2A' },
    subject: { public_id: 'M1', code: 'MAT' },
    timetable_session: { public_id: 'S1', weekday: 1, starts_at: '08:30', ends_at: '09:25' },
    roster: ROSTER,
    roll: null,
    ...over,
  }
}

export const YEAR = {
  public_id: 'Y1',
  code: '2026-27',
  starts_on: '2026-09-01',
  ends_on: '2027-06-30',
  status: 'activo',
  created_at: '2026-06-01T10:00:00Z',
  updated_at: '2026-06-01T10:00:00Z',
}

export function makeRouter(name: string, component: Component) {
  const routes = [
    ['attendance-day', '/asistencia'],
    ['attendance-roll', '/asistencia/pase'],
  ].map(([routeName, routePath]) => ({
    path: routePath!,
    name: routeName!,
    component: routeName === name ? component : stub,
    meta: { layout: 'app' as const },
  }))

  return createRouter({ history: createMemoryHistory(), routes })
}

export async function mountView(name: string, component: Component, url: string) {
  const router = makeRouter(name, component)

  await router.push(url)
  await router.isReady()

  const wrapper = mount(component, {
    global: { plugins: [i18n, router] },
    attachTo: document.body,
  }) as VueWrapper

  await flushPromises()
  await nextTick()

  return { wrapper, router }
}

export function buttonByText(text: string): HTMLButtonElement | undefined {
  return [...document.body.querySelectorAll<HTMLButtonElement>('button')].find(
    (b) => b.textContent?.trim() === text,
  )
}
