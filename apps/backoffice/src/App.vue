<script setup lang="ts">
/** P-07 y P-06: marco (cabecera y navegación si hay sesión), título del documento, foco al navegar y diálogo transversal. */
import { nextTick, watch, watchEffect } from 'vue'
import { useRoute } from 'vue-router'

import { useT } from '@/i18n'
import AppHeader from '@/layouts/AppHeader.vue'
import ReauthenticationDialog from '@/session/ReauthenticationDialog.vue'
import { me } from '@/session/session'

const t = useT()
const route = useRoute()

watchEffect(() => {
  if (route.meta.title) {
    document.title = `${t(route.meta.title)} · ${t('app.title')}`
  }
})

watch(
  () => route.path,
  async (_, previous) => {
    if (previous !== undefined && previous !== '/') {
      await nextTick()
      document.getElementById('main-content')?.focus()
    }
  },
)
</script>

<template>
  <div class="bg-background text-foreground min-h-svh">
    <a
      href="#main-content"
      class="bg-background sr-only focus:not-sr-only focus:absolute focus:z-50 focus:rounded-md focus:p-3 focus:ring-3"
      >{{ t('app.skipToContent') }}</a
    >
    <AppHeader v-if="me && !route.meta.public" />
    <main id="main-content" tabindex="-1" class="mx-auto max-w-6xl px-4 py-6 outline-none">
      <RouterView />
    </main>
    <ReauthenticationDialog />
  </div>
</template>
