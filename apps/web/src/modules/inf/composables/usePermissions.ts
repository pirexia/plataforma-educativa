/** `RN-CORE-61`: una acción se muestra si y solo si `/me.permissions` contiene el permiso de su *endpoint*; nunca por rol. */
import { computed } from 'vue'
import { useSession } from '@/session/useSession'

export function usePermissions() {
  const { user } = useSession()
  const granted = computed<readonly string[]>(() => user.value?.permissions ?? [])

  return { can: (code: string): boolean => granted.value.includes(code), granted }
}
