<script setup lang="ts">
/**
 * P-04: QR dibujado con `uqr` como SVG (sin `v-html` ni estilos en línea, CSP `style-src 'self'`). Negro sobre blanco fijos a
 * propósito, también en modo oscuro: es lo que leen las cámaras.
 */
import { computed } from 'vue'
import { encode } from 'uqr'

const props = defineProps<{ value: string; label: string }>()

const qr = computed(() => {
  const { size, data } = encode(props.value, { border: 4 })
  const path = data
    .flatMap((row, y) => row.map((dark, x) => (dark ? `M${x} ${y}h1v1h-1z` : '')))
    .join('')

  return { size, path }
})
</script>

<template>
  <svg
    role="img"
    :aria-label="label"
    :viewBox="`0 0 ${qr.size} ${qr.size}`"
    shape-rendering="crispEdges"
    class="size-56 max-w-full self-center"
  >
    <rect :width="qr.size" :height="qr.size" fill="#ffffff" />
    <path :d="qr.path" fill="#000000" />
  </svg>
</template>
