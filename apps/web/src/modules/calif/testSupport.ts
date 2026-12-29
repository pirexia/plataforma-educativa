/** Utilidades de los tests de `calif`. Datos ficticios (`REQ-SEED-005`). */
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import type { Component } from 'vue'
import { createMemoryHistory, createRouter, type Router } from 'vue-router'
import { i18n } from '@/i18n'

const stub = { template: '<div/>' }

export function year(id: string, code: string, status: string) {
  return {
    public_id: id,
    code,
    starts_on: '2025-09-01',
    ends_on: '2026-06-30',
    status,
    created_at: '2025-06-01T10:00:00Z',
    updated_at: '2025-06-01T10:00:00Z',
  }
}

const AUDIT = { created_at: '2025-09-10T10:00:00Z', updated_at: '2025-09-10T10:00:00Z' }

export function page<T>(rows: T[]) {
  return { data: rows, meta: { current_page: 1, per_page: 25, total: rows.length, last_page: 1 } }
}

export function period(over: Record<string, unknown> = {}) {
  return {
    public_id: 'P1',
    academic_year: 'Y1',
    education_level: 'L1',
    kind: 'final',
    academic_period: null,
    position: 1,
    name: 'Final ficticia',
    name_translations: { 'es-ES': 'Final ficticia' },
    ...AUDIT,
    ...over,
  }
}

export function evaluation(over: Record<string, unknown> = {}) {
  return {
    public_id: 'E1',
    academic_year: 'Y1',
    evaluation_period: 'P1',
    evaluation_period_name: 'Final ficticia',
    evaluation_period_kind: 'final',
    group: 'G1',
    group_name: 'Grupo A',
    can_approve: true,
    competencies_available: false,
    can_issue_report_cards: false,
    can_validate_report_cards: false,
    status: 'abierta',
    closed_at: null,
    published_at: null,
    ...AUDIT,
    ...over,
  }
}

export function level(over: Record<string, unknown> = {}) {
  return { public_id: 'L1', name: 'Etapa ficticia', ...over }
}

export function scale(over: Record<string, unknown> = {}) {
  return { public_id: 'S1', name: 'Numérica ficticia', ...over }
}

export function stubMatchMedia(): void {
  Object.defineProperty(window, 'matchMedia', {
    configurable: true,
    writable: true,
    value: (query: string) => ({
      matches: false,
      media: query,
      addEventListener: () => undefined,
      removeEventListener: () => undefined,
    }),
  })
}

export async function mountView(
  name:
    | 'calif-config'
    | 'calif-group-evaluations'
    | 'calif-competency-catalog'
    | 'calif-report-cards'
    | 'calif-report-settings',
  component: Component,
  url: string,
): Promise<{ wrapper: VueWrapper; router: Router }> {
  const routes = [
    ['calif-config', '/evaluacion/configuracion'],
    ['calif-group-evaluations', '/evaluacion/grupos'],
    ['calif-grading', '/evaluacion/grupos/:id'],
    ['calif-competency-results', '/evaluacion/grupos/:id/competencias'],
    ['calif-competency-catalog', '/evaluacion/configuracion/competencias/:id'],
    ['calif-report-cards', '/evaluacion/boletines'],
    ['calif-report-settings', '/evaluacion/boletines/ajustes'],
  ].map(([routeName, path]) => ({
    path: path!,
    name: routeName!,
    component: routeName === name ? component : stub,
    meta: { layout: 'app' as const, academicYearScoped: true },
  }))
  const router = createRouter({ history: createMemoryHistory(), routes })

  await router.push(url)
  await router.isReady()

  const wrapper = mount(component, {
    global: { plugins: [i18n, router] },
    attachTo: document.body,
  }) as VueWrapper

  await flushPromises()

  return { wrapper, router }
}

export function buttons(text: string): HTMLButtonElement[] {
  return [...document.body.querySelectorAll<HTMLButtonElement>('button')].filter((button) =>
    (button.getAttribute('aria-label') ?? button.textContent ?? '').includes(text),
  )
}

export async function click(element: HTMLElement | undefined): Promise<void> {
  if (!element) throw new Error('No existe el elemento')

  element.click()
  await flushPromises()
}

/** Botón del `ConfirmDialog` abierto (el de confirmar es el último). */
export function confirmButton(): HTMLButtonElement | undefined {
  const dialog = document.body.querySelector('[data-slot="confirm-dialog"]')

  return dialog ? [...dialog.querySelectorAll('button')].pop() : undefined
}
