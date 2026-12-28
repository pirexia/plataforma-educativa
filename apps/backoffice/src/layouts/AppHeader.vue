<script setup lang="ts">
/** P-07 y P-05: identidad y roles propios, navegación filtrada por capacidad (`CA-BOUI-010`) y cierre de sesión. */
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'

import { logout } from '@/api/auth'
import { genericErrorMessage, problemStatus } from '@/api/problem'
import { Button } from '@/components/ui/button'
import { useT } from '@/i18n'
import { can, clearSession, me } from '@/session/session'

const t = useT()
const router = useRouter()
const busy = ref(false)
const error = ref<string | null>(null)

const links = computed(() =>
  me.value?.mfa_enrolled
    ? [
        { name: 'tenants', label: 'nav.tenants', capability: 'tenant.leer' },
        { name: 'tenant-new', label: 'nav.tenantNew', capability: 'tenant.crear' },
        {
          name: 'dual-authorizations',
          label: 'nav.dualAuthorizations',
          capability: 'autorizacion.leer',
        },
        { name: 'flags', label: 'nav.flags', capability: 'flag.leer' },
        { name: 'metrics', label: 'nav.metrics', capability: 'metrica.leer' },
        { name: 'admins', label: 'nav.admins', capability: 'admin.leer' },
        { name: 'ip-allowlist', label: 'nav.ipAllowlist', capability: 'ip_allowlist.leer' },
        { name: 'action-log', label: 'nav.audit', capability: 'auditoria_plataforma.leer' },
      ].filter((link) => can(link.capability))
    : [],
)

const roles = computed(() => (me.value?.roles ?? []).map((role) => t(`roles.${role}`)).join(', '))

async function signOut(): Promise<void> {
  if (busy.value) {
    return
  }

  busy.value = true
  error.value = null

  try {
    await logout()
  } catch (cause) {
    // Con `401` la sesión ya no existe; con cualquier otro fallo sigue viva y se dice.
    if (problemStatus(cause) !== 401) {
      error.value = genericErrorMessage(cause, t)
      busy.value = false

      return
    }
  }

  clearSession()
  await router.push({ name: 'login' })
}
</script>

<template>
  <header class="border-border border-b">
    <div class="mx-auto flex max-w-6xl flex-wrap items-center gap-x-6 gap-y-2 px-4 py-3">
      <p class="font-semibold">{{ t('app.title') }}</p>
      <nav v-if="links.length" :aria-label="t('nav.label')">
        <ul class="flex flex-wrap gap-1">
          <li v-for="link in links" :key="link.name">
            <RouterLink
              :to="{ name: link.name }"
              class="focus-visible:ring-ring/50 hover:bg-muted flex min-h-11 items-center rounded-md px-3 text-sm outline-none focus-visible:ring-3"
              exact-active-class="bg-muted font-medium underline underline-offset-4"
              >{{ t(link.label) }}</RouterLink
            >
          </li>
        </ul>
      </nav>
      <div class="ml-auto flex flex-wrap items-center gap-3 text-sm">
        <p class="min-w-0">
          <span class="block font-medium break-words">{{ me?.name }}</span>
          <span class="text-muted-foreground block">{{ roles }}</span>
        </p>
        <Button
          variant="outline"
          class="min-h-11"
          :aria-disabled="busy || undefined"
          @click="signOut"
        >
          {{ t('nav.signOut') }}
        </Button>
      </div>
      <p v-if="error" role="alert" class="text-destructive w-full text-sm">{{ error }}</p>
    </div>
  </header>
</template>
