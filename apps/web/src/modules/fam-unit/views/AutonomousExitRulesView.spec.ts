/**
 * `REQ-PRL/funcional.md §8` (`1.14c-b`), `REQ-PRL-004`, `CA-PRL-057`, `OPEN-PRL-06` A: pantalla «Salida autónoma: edades
 * mínimas». Una fila por etapa, la de Infantil «no admitida» y sin edición, fijar/cambiar/borrar con
 * `regla_salida_autonoma.actualizar` y confirmación en el borrado, y el estado refrescado. Datos ficticios (`REQ-SEED-005`).
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { VueWrapper } from '@vue/test-utils'
import { flushPromises } from '@vue/test-utils'
import { ApiError } from '@/api/client'
import { setLocale } from '@/i18n'
import * as famApi from '../api'
import { ageRule, buttonByLabel, fill, mountView, stubMatchMedia, submitForm } from '../testSupport'

vi.mock('../api')
vi.mock('@/session/useSession', async () => {
  const { shallowRef } = await import('vue')
  const user = shallowRef<{ public_id: string; permissions: string[] } | null>(null)

  return {
    useSession: () => ({ user }),
    __setPermissions: (permissions: string[]) => {
      user.value = { public_id: 'ME', permissions }
    },
  }
})

const session = (await import('@/session/useSession')) as unknown as {
  __setPermissions: (permissions: string[]) => void
}
const { default: AutonomousExitRulesView } = await import('./AutonomousExitRulesView.vue')

const wrappers: VueWrapper[] = []

async function open() {
  const mounted = await mountView(
    'fam-unit-autonomous-exit-rules',
    AutonomousExitRulesView,
    '/configuracion/salida-autonoma',
  )

  wrappers.push(mounted.wrapper)

  return mounted
}

function rows(): HTMLElement[] {
  return [...document.body.querySelectorAll<HTMLElement>('tbody tr')]
}

function rowOf(stage: string): HTMLElement {
  return rows().find((row) => row.textContent?.includes(stage))!
}

beforeEach(() => {
  setLocale('es')
  stubMatchMedia()
  for (const fn of Object.values(famApi)) {
    if (typeof fn === 'function' && 'mockReset' in fn) (fn as ReturnType<typeof vi.fn>).mockReset()
  }
  vi.mocked(famApi.listAutonomousExitAgeRules).mockResolvedValue({ data: [ageRule()] } as never)
  session.__setPermissions(['regla_salida_autonoma.leer', 'regla_salida_autonoma.actualizar'])
})

afterEach(() => {
  while (wrappers.length > 0) wrappers.pop()!.unmount()
  document.body.innerHTML = ''
})

describe('REQ-PRL-004 CA-PRL-057: una fila por etapa', () => {
  it('pinta Infantil «no admitida», la regla de primaria y «sin edad fijada» en las demás', async () => {
    await open()

    expect(rows()).toHaveLength(6)
    expect(rowOf('Educación Infantil').textContent).toContain('No admitida')
    expect(rowOf('Educación Primaria').textContent).toContain('10')
    expect(rowOf('ESO').textContent).toContain('Sin edad fijada')
    // Estado con texto e icono (WCAG 1.4.1).
    expect(rowOf('Educación Infantil').querySelector('svg[aria-hidden="true"]')).not.toBeNull()
  })

  it('la fila de Infantil no es editable: ninguna acción', async () => {
    await open()

    expect(rowOf('Educación Infantil').querySelector('button')).toBeNull()
    expect(buttonByLabel('Cambiar la edad mínima de Educación Primaria')).toBeDefined()
  })

  it('con solo .leer no hay ninguna acción de escritura (INV-002)', async () => {
    session.__setPermissions(['regla_salida_autonoma.leer'])
    await open()

    expect(rowOf('Educación Primaria').textContent).toContain('10')
    expect(document.body.querySelector('tbody button')).toBeNull()
  })
})

describe('REQ-PRL-004 CA-PRL-057: fijar, cambiar y borrar', () => {
  it('fija la edad de una etapa sin regla y se refleja', async () => {
    vi.mocked(famApi.putAutonomousExitAgeRule).mockResolvedValue(
      ageRule({ stage: 'eso', min_age_years: 12 }) as never,
    )
    vi.mocked(famApi.listAutonomousExitAgeRules)
      .mockResolvedValueOnce({ data: [ageRule()] } as never)
      .mockResolvedValueOnce({
        data: [ageRule(), ageRule({ public_id: 'R2', stage: 'eso', min_age_years: 12 })],
      } as never)
    await open()
    buttonByLabel('Fijar la edad mínima de ESO')!.click()
    await flushPromises()

    expect(document.body.querySelector('[role="dialog"]')?.textContent).toContain(
      'Edad mínima de ESO',
    )

    await fill('#fam-unit-ae-rule-age', '12')
    await submitForm('fam-unit-autonomous-exit-rule')

    expect(famApi.putAutonomousExitAgeRule).toHaveBeenCalledWith('eso', 12)
    expect(rowOf('ESO').textContent).toContain('12')
    expect(document.body.textContent).toContain('Edad mínima guardada.')
  })

  it('una edad fuera de 1 a 18 se rechaza en el diálogo con aria-invalid y sin petición', async () => {
    await open()
    buttonByLabel('Cambiar la edad mínima de Educación Primaria')!.click()
    await flushPromises()
    await fill('#fam-unit-ae-rule-age', '19')
    await submitForm('fam-unit-autonomous-exit-rule')

    expect(famApi.putAutonomousExitAgeRule).not.toHaveBeenCalled()
    expect(document.body.textContent).toContain('Indique una edad entera entre 1 y 18.')
    expect(document.getElementById('fam-unit-ae-rule-age')!.getAttribute('aria-invalid')).toBe(
      'true',
    )
  })

  it('un 422 del servidor se muestra en el diálogo', async () => {
    vi.mocked(famApi.putAutonomousExitAgeRule).mockRejectedValue(
      new ApiError('x', 422, {
        type: 'urn:pge:error:validation',
        status: 422,
        detail: 'Datos no válidos.',
        errors: { min_age_years: [{ code: 'x', message: 'La edad no es válida.' }] },
      }),
    )
    await open()
    buttonByLabel('Cambiar la edad mínima de Educación Primaria')!.click()
    await flushPromises()
    await fill('#fam-unit-ae-rule-age', '11')
    await submitForm('fam-unit-autonomous-exit-rule')

    expect(document.body.querySelector('[role="dialog"]')?.textContent).toContain(
      'La edad no es válida.',
    )
  })

  it('borrar pide confirmación y, tras confirmar, la etapa queda sin edad fijada', async () => {
    vi.mocked(famApi.deleteAutonomousExitAgeRule).mockResolvedValue(null as never)
    vi.mocked(famApi.listAutonomousExitAgeRules)
      .mockResolvedValueOnce({ data: [ageRule()] } as never)
      .mockResolvedValueOnce({ data: [] } as never)
    await open()
    buttonByLabel('Borrar la edad mínima de Educación Primaria')!.click()
    await flushPromises()

    expect(document.body.textContent).toContain('nadie de esta etapa podrá salir solo')
    expect(famApi.deleteAutonomousExitAgeRule).not.toHaveBeenCalled()
    ;[...document.body.querySelectorAll<HTMLButtonElement>('[role="alertdialog"] button')]
      .find((item) => item.textContent?.includes('Borrar edad'))!
      .click()
    await flushPromises()

    expect(famApi.deleteAutonomousExitAgeRule).toHaveBeenCalledWith('R1')
    expect(rowOf('Educación Primaria').textContent).toContain('Sin edad fijada')
    expect(document.body.textContent).toContain('Edad mínima borrada.')
  })
})
