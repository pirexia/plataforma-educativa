<script setup lang="ts">
import { useT } from '@/i18n'

const t = useT()
</script>

<template>
  <div class="flex flex-col items-center gap-2 py-8 text-center">
    <h1 class="text-xl font-semibold">{{ t('shell.states.error.notFound.title') }}</h1>
    <p>{{ t('shell.states.error.notFound.text') }}</p>
    <RouterLink to="/" class="text-primary-on-background underline">{{
      t('nav.tenants')
    }}</RouterLink>
  </div>
</template>
