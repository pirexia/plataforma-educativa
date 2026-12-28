/** `funcional.md §13.6.2` punto 12: salir de la pantalla con cambios sin guardar pide confirmación. */
import { onBeforeUnmount, watch } from 'vue'
import { onBeforeRouteLeave, onBeforeRouteUpdate } from 'vue-router'
import { useConfirm } from '@/components/useConfirm'
import { useT } from '@/i18n'

export function useUnsaved(dirty: () => boolean) {
  const t = useT()
  const confirm = useConfirm()

  async function mayLeave(): Promise<boolean> {
    if (!dirty()) return true

    return confirm.ask({
      title: t('inf.leave.title'),
      description: t('inf.leave.text'),
      confirmLabel: t('inf.leave.confirm'),
      cancelLabel: t('inf.leave.stay'),
      destructive: true,
    })
  }

  onBeforeRouteLeave(() => mayLeave())
  onBeforeRouteUpdate(() => mayLeave())

  function onBeforeUnload(event: BeforeUnloadEvent): void {
    event.preventDefault()
    event.returnValue = ''
  }

  watch(dirty, (value) => {
    if (value) window.addEventListener('beforeunload', onBeforeUnload)
    else window.removeEventListener('beforeunload', onBeforeUnload)
  })
  onBeforeUnmount(() => window.removeEventListener('beforeunload', onBeforeUnload))

  return { confirm, mayLeave }
}
