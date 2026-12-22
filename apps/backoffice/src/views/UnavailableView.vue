<script setup lang="ts">
/** `GET /me` no respondió (sin red, `429`, `403` de IP o error): pantalla genérica sin revelar la causa (`api.md §5`). */
import { computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import ErrorState from '@/layouts/components/ErrorState.vue'
import { resolveErrorState } from '@/layouts/errorState'
import { safeRedirect } from '@/router/redirect'
import { sessionFailure } from '@/session/session'

const route = useRoute()
const router = useRouter()

const state = computed(
  () => resolveErrorState(sessionFailure.value) ?? { kind: 'unexpected' as const },
)
</script>

<template>
  <ErrorState :state="state" @retry="router.push(safeRedirect(route.query.redirect))" />
</template>
