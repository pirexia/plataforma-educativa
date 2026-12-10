/**
 * `docs/modulos/REQ-PRL/funcional.md` «Paso `1.14c`» §8 (fila Conserjería), `CA-PRL-058` (`1.14c-b` T2), `RN-PRL-26`,
 * `RN-PRL-27`, `REQ-PRL-004`, `REQ-FAM-UNIT-005`: indicador «Puede salir solo» / «No puede salir solo» (texto e icono) y
 * acción «Registrar salida autónoma» en la lista de puerta. Datos ficticios (`REQ-SEED-005`).
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, type VueWrapper } from '@vue/test-utils'
import { ApiError } from '@/api/client'
import { setLocale } from '@/i18n'
import * as prlApi from '../api'
import { useDoorContext } from '../composables/useDoorContext'
import { buttonByText, doorList, mountView, pickupEntry, stubMatchMedia } from '../testSupport'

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
const { default: DoorStudentView } = await import('./DoorStudentView.vue')

const wrappers: VueWrapper[] = []
const REGISTER = 'Registrar salida autónoma'

async function open(allowed: boolean) {
  vi.mocked(prlApi.getDoorPickupList).mockResolvedValue(
    doorList([pickupEntry()], { autonomous_exit_allowed: allowed }) as never,
  )

  const mounted = await mountView('prl-door-student', DoorStudentView, '/conserjeria/alumnos/P1')

  wrappers.push(mounted.wrapper)

  return mounted
}

function text(): string {
  return document.body.textContent ?? ''
}

function indicator(): HTMLElement {
  const found = document.body.querySelector<HTMLElement>(
    '[data-slot="prl-autonomous-exit-indicator"]',
  )

  if (!found) throw new Error('No existe el indicador')

  return found
}

function problem(status: number, body: Record<string, unknown>) {
  return new ApiError(`HTTP ${status}`, status, body, new Headers())
}

async function click(target: HTMLElement | undefined): Promise<void> {
  if (!target) throw new Error('No existe el botón')

  target.click()
  await flushPromises()
}

function confirmButton(): HTMLButtonElement {
  const found = document.body.querySelector<HTMLButtonElement>(
    '[data-slot="prl-autonomous-exit-dialog"] button[type="submit"]',
  )

  if (!found) throw new Error('No existe el botón de confirmar')

  return found
}

beforeEach(() => {
  setLocale('es')
  stubMatchMedia()
  useDoorContext().clear()
  vi.mocked(prlApi.getDoorPickupList).mockReset()
  vi.mocked(prlApi.createStudentMovement).mockReset()
  vi.mocked(prlApi.createStudentMovement).mockResolvedValue({
    public_id: 'M1',
    student_person: 'P1',
    direction: 'salida',
    basis: 'autonoma',
    picked_up_by: null,
    verification_method: null,
    autonomous_exit_authorization: 'AU1',
    occurred_at: '2026-11-03T09:40:00Z',
  } as never)
  session.__setPermissions(['entrega_menor.leer', 'entrega_menor.crear'])
})

afterEach(() => {
  while (wrappers.length > 0) wrappers.pop()!.unmount()
  document.body.innerHTML = ''
})

describe('CA-PRL-058 RN-PRL-27: indicador de salida autónoma en la puerta', () => {
  it('autorizado: «Puede salir solo» con icono y el botón; una sola lectura, sin petición extra', async () => {
    await open(true)

    expect(indicator().textContent).toContain('Puede salir solo')
    expect(indicator().textContent).not.toContain('No puede salir solo')
    expect(indicator().querySelector('svg[aria-hidden="true"]')).not.toBeNull()
    expect(buttonByText(REGISTER)).toBeDefined()
    expect(prlApi.getDoorPickupList).toHaveBeenCalledTimes(1)
  })

  it('no autorizado: «No puede salir solo», con otro icono, y el botón NO aparece', async () => {
    await open(true)

    const iconAllowed = indicator().querySelector('svg')?.getAttribute('class')

    wrappers.pop()!.unmount()
    await open(false)

    expect(indicator().textContent).toContain('No puede salir solo')
    expect(indicator().querySelector('svg[aria-hidden="true"]')).not.toBeNull()
    expect(indicator().querySelector('svg')?.getAttribute('class')).not.toBe(iconAllowed)
    expect(buttonByText(REGISTER)).toBeUndefined()
    expect(text()).not.toContain(REGISTER)
  })

  it('sin `entrega_menor.crear` el indicador se ve pero el botón no (INV-002)', async () => {
    session.__setPermissions(['entrega_menor.leer'])
    await open(true)

    expect(indicator().textContent).toContain('Puede salir solo')
    expect(buttonByText(REGISTER)).toBeUndefined()
  })

  it('el indicador no muestra motivo, fecha de nacimiento ni etapa (RN-PRL-27)', async () => {
    await open(false)

    expect(indicator().textContent).not.toMatch(/edad|nacimiento|etapa|infantil|primaria/i)
  })
})

describe('CA-PRL-058 RN-PRL-26: registrar la salida autónoma', () => {
  it('el diálogo es modal con título; envía `exit_mode: autonoma` sin picked_up_by ni verification_method y avisa', async () => {
    await open(true)
    await click(buttonByText(REGISTER))

    const dialog = document.body.querySelector('[role="dialog"]')

    expect(dialog).not.toBeNull()
    expect(dialog?.textContent).toContain('Registrar salida autónoma')

    await click(confirmButton())

    const [payload, key] = vi.mocked(prlApi.createStudentMovement).mock.calls[0]!

    expect(payload).toMatchObject({
      student_person: 'P1',
      direction: 'salida',
      exit_mode: 'autonoma',
      delivered_by: null,
    })
    expect(payload).not.toHaveProperty('picked_up_by')
    expect(payload).not.toHaveProperty('verification_method')
    expect(key).toHaveLength(36)
    expect(document.body.querySelector('[data-slot="prl-autonomous-exit-dialog"]')).toBeNull()
    expect(text()).toMatch(/Salida autónoma registrada a las \d/)
  })

  it('422 autonomous_exit_not_authorized: un solo texto sin motivo, nada se reintenta y se ofrece recargar', async () => {
    await open(true)
    vi.mocked(prlApi.createStudentMovement).mockRejectedValueOnce(
      problem(422, {
        detail: 'texto crudo del servidor',
        errors: {
          exit_mode: [{ code: 'prl.movement.autonomous_exit_not_authorized', message: 'crudo' }],
        },
      }),
    )
    await click(buttonByText(REGISTER))
    await click(confirmButton())

    const dialog = document.body.querySelector('[data-slot="prl-autonomous-exit-dialog"]')

    expect(dialog?.textContent).toContain('No consta autorización vigente para salir solo.')
    expect(dialog?.textContent).not.toContain('crudo')
    expect(dialog?.textContent).not.toMatch(/edad|etapa|nacimiento|retirada/i)
    expect(confirmButton().disabled).toBe(true)

    await click(
      Array.from(dialog!.querySelectorAll('button')).find((b) =>
        (b.textContent ?? '').includes('Volver a cargar la lista'),
      ),
    )

    expect(prlApi.getDoorPickupList).toHaveBeenCalledTimes(2)
    expect(prlApi.createStudentMovement).toHaveBeenCalledTimes(1)
  })

  it('429 y errores sin código: mensaje del servidor traducido, con espera, sin reintento automático', async () => {
    await open(true)
    vi.mocked(prlApi.createStudentMovement).mockRejectedValueOnce(
      new ApiError(
        'HTTP 429',
        429,
        { detail: 'Demasiadas consultas.' },
        new Headers({ 'Retry-After': '30' }),
      ),
    )
    await click(buttonByText(REGISTER))
    await click(confirmButton())

    expect(text()).toContain('Demasiadas consultas.')
    expect(text()).toContain('30 segundos')
    expect(prlApi.createStudentMovement).toHaveBeenCalledTimes(1)
  })
})
