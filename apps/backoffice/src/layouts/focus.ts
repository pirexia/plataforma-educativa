/**
 * WCAG 2.2 AA (2.4.3, `CA-BOUI-015`): cuando una acción retira del DOM el control que tenía el foco (cerrar un panel, completar
 * un envío), se lleva a un destino estable para que no caiga en `body`.
 */
import { nextTick } from 'vue'

export async function focusWhenRendered(
  target: () => HTMLElement | null | undefined,
): Promise<void> {
  await nextTick()
  target()?.focus()
}

export const byTestId = (id: string) => () =>
  document.querySelector<HTMLElement>(`[data-testid="${id}"]`)
