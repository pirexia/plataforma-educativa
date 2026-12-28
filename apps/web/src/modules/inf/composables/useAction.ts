/** Una acción de escritura con su estado: ocupada, mensaje y errores por campo (`CA-INF-138`: lo escrito no se pierde). */
import { ref } from 'vue'
import { useT } from '@/i18n'
import { actionErrorText, fieldErrors } from './problem'

export function useAction() {
  const t = useT()
  const busy = ref(false)
  const message = ref('')
  const failed = ref(false)
  const errors = ref<Record<string, string[]>>({})

  function reset(): void {
    message.value = ''
    failed.value = false
    errors.value = {}
  }

  async function run(action: () => Promise<unknown>, success: string): Promise<boolean> {
    if (busy.value) return false

    busy.value = true
    reset()

    try {
      await action()
      message.value = success

      return true
    } catch (err) {
      failed.value = true
      errors.value = fieldErrors(err)
      message.value = actionErrorText(err, t)

      return false
    } finally {
      busy.value = false
    }
  }

  return { busy, message, failed, errors, run, reset }
}
