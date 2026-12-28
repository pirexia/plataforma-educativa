/** `CA-INF-136`, `RN-INF-27`: la misma clave al reintentar el mismo contenido; otra si cambia. */
import { ulid } from '@/lib/ulid'

export function useAttempt() {
  let last: { content: string; key: string } | null = null

  return {
    keyFor(content: unknown): string {
      const text = JSON.stringify(content)

      if (last?.content !== text) last = { content: text, key: ulid() }

      return last.key
    },
    reset(): void {
      last = null
    },
  }
}
