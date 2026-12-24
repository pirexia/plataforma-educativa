<script setup lang="ts">
/**
 * `docs/modulos/REQ-COM/funcional.md §8` (REQ-CORE-007, 1.19a-2): campana de avisos en la cabecera. No es una entrada de
 * menú: enlaza a `/avisos`. Sondeo de `unread-count` cada 60 s **solo con la pestaña visible**, además de al cargar y al
 * recuperar el foco (`RN-COM-18`: el sondeo no refresca la sesión). El contador se anuncia con `aria-live="polite"`,
 * sin robar el foco.
 */
import { computed, onBeforeUnmount, onMounted } from 'vue'
import { Bell } from '@lucide/vue'
import { useT } from '@/i18n'
import { refreshUnreadNotificationCount, unreadNotificationCount } from '@/modules/core/api'

const POLL_MS = 60_000

const t = useT()

const count = computed(() => unreadNotificationCount.value)
const badge = computed(() => (count.value > 99 ? '99+' : String(count.value)))
const announcement = computed(() =>
  count.value > 0
    ? t('core.notifications.bell.unread', { count: count.value })
    : t('core.notifications.bell.none'),
)

let timer: ReturnType<typeof setInterval> | null = null

function stop(): void {
  if (timer !== null) {
    clearInterval(timer)
    timer = null
  }
}

/** Con la pestaña visible: consulta ya y sigue cada minuto. Oculta: no consulta. */
function resume(): void {
  stop()

  if (document.visibilityState !== 'visible') {
    return
  }

  void refreshUnreadNotificationCount()
  timer = setInterval(() => void refreshUnreadNotificationCount(), POLL_MS)
}

onMounted(() => {
  // El recuento es de la sesión: no se conserva el de un usuario anterior.
  unreadNotificationCount.value = 0
  resume()
  document.addEventListener('visibilitychange', resume)
  window.addEventListener('focus', resume)
})

onBeforeUnmount(() => {
  stop()
  document.removeEventListener('visibilitychange', resume)
  window.removeEventListener('focus', resume)
})
</script>

<template>
  <RouterLink
    :to="{ name: 'core-notifications' }"
    data-slot="notification-bell"
    class="hover:bg-muted focus-visible:ring-ring/50 relative flex min-h-11 min-w-11 items-center justify-center rounded-md outline-none focus-visible:ring-3"
    :aria-label="`${t('core.notifications.bell.label')}. ${announcement}`"
  >
    <Bell class="size-5" aria-hidden="true" />
    <span
      v-if="count > 0"
      data-slot="notification-count"
      aria-hidden="true"
      class="bg-primary text-primary-foreground absolute top-0.5 right-0.5 min-w-4 rounded-md px-1 text-center text-xs leading-4 font-semibold"
    >
      {{ badge }}
    </span>
  </RouterLink>
  <span class="sr-only" aria-live="polite" aria-atomic="true">{{ announcement }}</span>
</template>
