/** `RN-BO-08`, P-06: el cliente HTTP pide reautenticación y espera a que el diálogo responda. */
import { ref } from 'vue'

export const reauthenticationOpen = ref(false)

let settle: ((done: boolean) => void) | null = null

export function requestReauthentication(): Promise<boolean> {
  reauthenticationOpen.value = true

  return new Promise((resolve) => {
    settle = resolve
  })
}

export function finishReauthentication(done: boolean): void {
  reauthenticationOpen.value = false
  settle?.(done)
  settle = null
}
