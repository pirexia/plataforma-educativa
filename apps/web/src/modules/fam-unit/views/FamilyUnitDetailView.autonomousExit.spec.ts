/**
 * `REQ-PRL/funcional.md §8` (`1.14c-b`), `REQ-PRL-004`, `REQ-FAM-UNIT-005`, `CA-PRL-056`: sección «Salida autónoma» de la
 * ficha de familia. Visibilidad por permiso (`INV-002`), estado con texto e icono, alta en diálogo con el texto legal
 * **publicado**, retirada con confirmación, estado actualizado sin recargar y errores de dominio traducidos (nunca el
 * código crudo). Datos ficticios (`REQ-SEED-005`).
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { VueWrapper } from '@vue/test-utils'
import { flushPromises } from '@vue/test-utils'
import { ApiError } from '@/api/client'
import { setLocale } from '@/i18n'
import * as famApi from '../api'
import {
  autonomousExit,
  buttonByLabel,
  chooseOption,
  familyUnit,
  fill,
  guardian,
  mountView,
  page,
  stubMatchMedia,
  student,
  submitForm,
  termsVersion,
} from '../testSupport'

vi.mock('../api')
vi.mock('@/modules/core/api', () => ({ listUsers: vi.fn() }))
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
const { default: FamilyUnitDetailView } = await import('./FamilyUnitDetailView.vue')

const wrappers: VueWrapper[] = []
const SECTION = '#fam-unit-autonomous-exit'
const READ = ['familia.leer', 'salida_autonoma.leer']
const WRITE = [...READ, 'salida_autonoma.crear', 'salida_autonoma.actualizar', 'texto_legal.leer']
const NEW_LUCAS = 'Registrar autorización de salida autónoma de Lucas Ejemplo Ruiz'
const WITHDRAW_LUCAS = 'Retirar la autorización de salida autónoma de Lucas Ejemplo Ruiz'

function problem(status: number, code: string, params: Record<string, unknown> = {}): ApiError {
  return new ApiError('x', status, {
    type: 'urn:pge:error:x',
    status,
    detail: 'mensaje-crudo-del-servidor',
    errors: { campo: [{ code, message: 'mensaje-crudo-del-servidor', params }] },
  })
}

async function open() {
  const mounted = await mountView('fam-unit-detail', FamilyUnitDetailView, '/familias/U1')

  wrappers.push(mounted.wrapper)

  return mounted
}

function section(): string {
  return document.body.querySelector(SECTION)?.closest('section')?.textContent ?? ''
}

function allText(): string {
  return document.body.textContent ?? ''
}

function confirmWithdraw(): HTMLButtonElement {
  return [...document.body.querySelectorAll<HTMLButtonElement>('[role="alertdialog"] button')].find(
    (item) => item.textContent?.includes('Retirar autorización'),
  )!
}

async function fillAndSubmit(): Promise<void> {
  await chooseOption('#fam-unit-ae-guardian', 'Marta Ejemplo Ruiz')
  await submitForm('fam-unit-autonomous-exit-form')
}

beforeEach(() => {
  setLocale('es')
  stubMatchMedia()
  for (const fn of Object.values(famApi)) {
    if (typeof fn === 'function' && 'mockReset' in fn) (fn as ReturnType<typeof vi.fn>).mockReset()
  }
  vi.mocked(famApi.getFamilyUnit).mockResolvedValue(familyUnit() as never)
  vi.mocked(famApi.listGuardians).mockResolvedValue(page([guardian()]) as never)
  vi.mocked(famApi.listFamilyUnitStudents).mockResolvedValue({
    data: [
      student(),
      student({ public_id: 'M2', student_person: 'P2', display_name: 'Irene Ejemplo Ruiz' }),
    ],
  } as never)
  vi.mocked(famApi.listAutonomousExitAuthorizations).mockResolvedValue(
    page([autonomousExit()]) as never,
  )
  vi.mocked(famApi.listTermsVersions).mockResolvedValue(
    page([
      termsVersion({
        public_id: 'V7',
        kind: 'autorizacion_salida_autonoma',
        version_number: 3,
        title: 'Salida autónoma del centro',
        status: 'publicada',
      }),
    ]) as never,
  )
  session.__setPermissions(WRITE)
})

afterEach(() => {
  while (wrappers.length > 0) wrappers.pop()!.unmount()
  document.body.innerHTML = ''
})

describe('REQ-PRL-004 CA-PRL-056: visibilidad por permiso (INV-002)', () => {
  it('sin salida_autonoma.leer la sección no existe y no se hace ninguna petición', async () => {
    session.__setPermissions(['familia.leer'])
    await open()

    expect(document.body.querySelector(SECTION)).toBeNull()
    expect(famApi.listAutonomousExitAuthorizations).not.toHaveBeenCalled()
  })

  it('solo con .leer se ve el estado pero no hay botones de alta ni de retirada', async () => {
    session.__setPermissions(READ)
    await open()

    expect(section()).toContain('Autorización vigente')
    expect(buttonByLabel(WITHDRAW_LUCAS)).toBeUndefined()
    expect(
      buttonByLabel('Registrar autorización de salida autónoma de Irene Ejemplo Ruiz'),
    ).toBeUndefined()
  })
})

describe('REQ-PRL-004 CA-PRL-056: estado por alumno', () => {
  it('muestra vigente con tutor, vigencia y quién la registró, y «sin autorización» para el otro alumno', async () => {
    await open()

    expect(famApi.listAutonomousExitAuthorizations).toHaveBeenCalledTimes(1)
    expect(vi.mocked(famApi.listAutonomousExitAuthorizations).mock.calls[0]![0]).toMatchObject({
      student_person: 'P1,P2',
    })

    const text = section()

    expect(text).toContain('Autorización vigente')
    expect(text).toContain('Marta Ejemplo Ruiz')
    expect(text).toContain('Sara Secretaría Ejemplo')
    expect(text).toContain('sin fecha de fin')
    expect(text).toContain('Sin autorización')
    // Estado con texto e icono, no solo color (WCAG 1.4.1).
    expect(
      document.body.querySelector('[data-slot="fam-unit-status"] svg[aria-hidden="true"]'),
    ).not.toBeNull()
  })

  it('una retirada muestra quién la retiró y cuándo', async () => {
    vi.mocked(famApi.listAutonomousExitAuthorizations).mockResolvedValue(
      page([
        autonomousExit({
          status: 'retirada',
          withdrawn_at: '2026-12-05T10:00:00Z',
          withdrawn_by: 'USR8',
          withdrawn_by_display_name: 'Dirección Ejemplo',
        }),
      ]) as never,
    )
    await open()

    expect(section()).toContain('Autorización retirada')
    expect(section()).toContain('Dirección Ejemplo')
    expect(buttonByLabel(WITHDRAW_LUCAS)).toBeUndefined()
    expect(buttonByLabel(NEW_LUCAS)).toBeDefined()
  })
})

describe('REQ-PRL-004 CA-PRL-056: alta en diálogo', () => {
  it('pide solo el texto publicado, crea con canal presencial y el estado cambia sin recargar la página', async () => {
    vi.mocked(famApi.createAutonomousExitAuthorization).mockResolvedValue(autonomousExit() as never)
    vi.mocked(famApi.listAutonomousExitAuthorizations)
      .mockResolvedValueOnce(page([]) as never)
      .mockResolvedValueOnce(page([autonomousExit()]) as never)
    await open()

    expect(section()).not.toContain('Autorización vigente')

    buttonByLabel(NEW_LUCAS)!.click()
    await flushPromises()

    expect(famApi.listTermsVersions).toHaveBeenCalledWith(
      expect.objectContaining({ kind: 'autorizacion_salida_autonoma', status: 'publicada' }),
    )
    expect(
      document.body.querySelector('[data-slot="fam-unit-autonomous-exit-form"]'),
    ).not.toBeNull()

    await fill('#fam-unit-ae-valid-until', '2027-06-30')
    await fillAndSubmit()

    expect(famApi.createAutonomousExitAuthorization).toHaveBeenCalledWith({
      student_person: 'P1',
      authorized_by: 'G1',
      terms_version: 'V7',
      channel: 'presencial',
      valid_until: '2027-06-30',
    })
    expect(famApi.listAutonomousExitAuthorizations).toHaveBeenCalledTimes(2)
    expect(section()).toContain('Autorización vigente')
    expect(section()).toContain('Autorización de salida autónoma registrada.')
    expect(document.body.querySelector('[data-slot="fam-unit-autonomous-exit-form"]')).toBeNull()
  })

  it('sin texto publicado avisa y no permite registrar', async () => {
    vi.mocked(famApi.listTermsVersions).mockResolvedValue(page([]) as never)
    vi.mocked(famApi.listAutonomousExitAuthorizations).mockResolvedValue(page([]) as never)
    await open()
    buttonByLabel(NEW_LUCAS)!.click()
    await flushPromises()

    expect(allText()).toContain('No hay un texto de autorización de salida autónoma publicado')
    expect(
      document.body.querySelector<HTMLButtonElement>(
        '[data-slot="fam-unit-autonomous-exit-form"] button[type="submit"]',
      )!.disabled,
    ).toBe(true)
  })

  it('con .crear y sin texto_legal.leer el botón está deshabilitado y explicado', async () => {
    session.__setPermissions([...READ, 'salida_autonoma.crear'])
    vi.mocked(famApi.listAutonomousExitAuthorizations).mockResolvedValue(page([]) as never)
    await open()

    const button = buttonByLabel(NEW_LUCAS)!

    expect(button.disabled).toBe(true)
    expect(
      document.getElementById(button.getAttribute('aria-describedby')!)?.textContent,
    ).toContain('textos legales')
    expect(famApi.listTermsVersions).not.toHaveBeenCalled()
  })

  it.each([
    ['guardian_not_eligible', {}, 'vínculo activo con representación legal'],
    ['student_not_eligible', { reason: 'first_cycle' }, 'Educación Infantil no puede salir solo'],
    ['student_not_eligible', { reason: 'no_rule' }, 'no tiene fijada una edad mínima'],
    ['student_not_eligible', { reason: 'no_stage' }, 'no se puede determinar su etapa'],
    ['student_not_eligible', { reason: 'not_student' }, 'no es un alumno del centro'],
    ['text_not_published', {}, 'no es la versión publicada'],
    ['valid_from_in_past', {}, 'no puede empezar antes de hoy'],
    ['already_active', {}, 'ya tiene una autorización de salida autónoma sin retirar'],
  ])(
    'el error %s %j se muestra traducido, nunca el código ni el texto crudo',
    async (code, params, expected) => {
      vi.mocked(famApi.listAutonomousExitAuthorizations).mockResolvedValue(page([]) as never)
      vi.mocked(famApi.createAutonomousExitAuthorization).mockRejectedValue(
        problem(code === 'already_active' ? 409 : 422, `fam_unit.autonomous_exit.${code}`, params),
      )
      await open()
      buttonByLabel(NEW_LUCAS)!.click()
      await flushPromises()
      await fillAndSubmit()

      const dialog = document.body.querySelector('[data-slot="fam-unit-autonomous-exit-form"]')!

      expect(dialog.textContent).toContain(expected)
      expect(dialog.textContent).not.toContain('fam_unit.autonomous_exit')
      expect(dialog.textContent).not.toContain('mensaje-crudo-del-servidor')
      // El diálogo sigue abierto y el error es un `alert` (región viva).
      expect(dialog.querySelector('[role="alert"]')).not.toBeNull()
    },
  )
})

describe('REQ-PRL-004 CA-PRL-056: retirada con confirmación', () => {
  it('pide confirmación, solo tras confirmar sale la petición y el estado pasa a retirada sin recargar', async () => {
    vi.mocked(famApi.withdrawAutonomousExitAuthorization).mockResolvedValue(
      autonomousExit() as never,
    )
    vi.mocked(famApi.listAutonomousExitAuthorizations)
      .mockResolvedValueOnce(page([autonomousExit()]) as never)
      .mockResolvedValueOnce(
        page([
          autonomousExit({
            status: 'retirada',
            withdrawn_at: '2026-12-05T10:00:00Z',
            withdrawn_by_display_name: 'Sara Secretaría Ejemplo',
          }),
        ]) as never,
      )
    await open()
    buttonByLabel(WITHDRAW_LUCAS)!.click()
    await flushPromises()

    expect(allText()).toContain('La retirada no se puede deshacer')
    expect(famApi.withdrawAutonomousExitAuthorization).not.toHaveBeenCalled()

    confirmWithdraw().click()
    await flushPromises()

    expect(famApi.withdrawAutonomousExitAuthorization).toHaveBeenCalledWith('AE1')
    expect(section()).toContain('Autorización retirada')
    expect(section()).toContain('Autorización de salida autónoma retirada.')
  })

  it('cancelar no envía nada y un 409 invalid_transition se muestra traducido', async () => {
    vi.mocked(famApi.withdrawAutonomousExitAuthorization).mockRejectedValue(
      problem(409, 'fam_unit.autonomous_exit.invalid_transition'),
    )
    await open()
    buttonByLabel(WITHDRAW_LUCAS)!.click()
    await flushPromises()
    ;[...document.body.querySelectorAll<HTMLButtonElement>('[role="alertdialog"] button')]
      .find((item) => item.textContent?.includes('Cancelar'))!
      .click()
    await flushPromises()

    expect(famApi.withdrawAutonomousExitAuthorization).not.toHaveBeenCalled()

    buttonByLabel(WITHDRAW_LUCAS)!.click()
    await flushPromises()
    confirmWithdraw().click()
    await flushPromises()

    expect(section()).toContain('La autorización ya está retirada.')
    expect(section()).not.toContain('fam_unit.autonomous_exit')
    expect(section()).not.toContain('mensaje-crudo-del-servidor')
  })
})
