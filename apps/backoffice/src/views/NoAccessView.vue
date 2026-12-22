<script setup lang="ts">
/** `interfaz.md §2.4`: sin la capacidad de la pantalla. El servidor lo decide igualmente. */
import { useT } from '@/i18n'

const t = useT()
</script>

<template>
  <div class="flex flex-col items-center gap-2 py-8 text-center">
    <h1 class="text-xl font-semibold">{{ t('shell.states.error.forbidden.title') }}</h1>
    <p>{{ t('shell.states.error.forbidden.text') }}</p>
  </div>
</template>
