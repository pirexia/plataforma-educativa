/** Envío de un formulario de la ficha: errores por campo, mensaje general y foco en el primer campo no válido. */
import { nextTick, ref } from 'vue'

import { ApiError, errorType, REAUTHENTICATION_REQUIRED_TYPE } from '@/api/client'
import { fieldErrors, genericErrorMessage, problemDetail } from '@/api/problem'
import { useT } from '@/i18n'

export function useFormSubmit() {
  const t = useT()
  const busy = ref(false)
  const errors = ref<Record<string, string[]>>({})
  const formError = ref<string | null>(null)

  function reset(): void {
    errors.value = {}
    formError.value = null
  }

  async function focusInvalid(form: HTMLElement | null): Promise<void> {
    await nextTick()
    form?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus()
  }

  /** Devuelve `true` si `action` terminó bien. `failed` recibe el error para lo específico de cada formulario. */
  async function run(
    form: HTMLElement | null,
    action: () => Promise<void>,
    failed?: (cause: unknown) => void,
  ): Promise<boolean> {
    if (busy.value) {
      return false
    }

    busy.value = true
    reset()

    try {
      await action()

      return true
    } catch (cause) {
      errors.value = fieldErrors(cause)

      if (cause instanceof ApiError && errorType(cause.body) === REAUTHENTICATION_REQUIRED_TYPE) {
        formError.value = t('tenantDetail.reauthCancelled')
      } else if (Object.keys(errors.value).length > 0) {
        formError.value = t('errors.validation')
      } else if (cause instanceof ApiError && cause.status === 409) {
        formError.value = problemDetail(cause) ?? genericErrorMessage(cause, t)
      } else {
        formError.value = genericErrorMessage(cause, t)
      }

      failed?.(cause)
      await focusInvalid(form)

      return false
    } finally {
      busy.value = false
    }
  }

  return { busy, errors, formError, reset, focusInvalid, run }
}
