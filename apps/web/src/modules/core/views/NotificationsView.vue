<script setup lang="ts">
/**
 * `/avisos` (`docs/modulos/REQ-COM/funcional.md §3.2`, REQ-CORE-007, 1.19a-2): los avisos propios, por cursor.
 *
 * - Título y cuerpo llegan compuestos por el servidor en el idioma de la petición: al cambiar de idioma se vuelven a
 *   pedir. Son texto plano y se pintan con interpolación, nunca con `v-html`.
 * - Abrir el enlace de un aviso lo marca leído (lo marca la SPA, `§3.2` punto 2). Solo se navega a rutas internas.
 */
import { computed, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { BellOff } from '@lucide/vue'
import { i18n, useT } from '@/i18n'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { useDataTableFormatters } from '@/data-table'
import EmptyState from '@/layouts/components/EmptyState.vue'
import ErrorState from '@/layouts/components/ErrorState.vue'
import LoadingState from '@/layouts/components/LoadingState.vue'
import { resolveErrorState } from '@/layouts/errorState'
import {
  listMyNotifications,
  markAllNotificationsRead,
  markNotificationRead,
  refreshUnreadNotificationCount,
  unreadNotificationCount,
} from '../api'
import { problemDetail } from '../composables/problem'
import type { AppNotification } from '../types'

const t = useT()
const router = useRouter()
const { formatDateTime } = useDataTableFormatters()

const items = ref<AppNotification[]>([])
const nextCursor = ref<string | null>(null)
const loading = ref(true)
const loadingMore = ref(false)
const loadError = ref<ReturnType<typeof resolveErrorState>>(null)
const actionError = ref<string | null>(null)
const statusMessage = ref('')

const hasUnread = computed(
  () => unreadNotificationCount.value > 0 || items.value.some((item) => item.read_at === null),
)

let generation = 0

async function load(): Promise<void> {
  const current = ++generation

  loadError.value = null

  try {
    const page = await listMyNotifications()

    if (current !== generation) {
      return
    }

    items.value = page.data
    nextCursor.value = page.meta.next_cursor
  } catch (err) {
    if (current === generation) {
      loadError.value = resolveErrorState(err)
    }
  } finally {
    if (current === generation) {
      loading.value = false
    }
  }

  void refreshUnreadNotificationCount()
}

async function loadMore(): Promise<void> {
  if (loadingMore.value || nextCursor.value === null) {
    return
  }

  const current = generation

  loadingMore.value = true
  actionError.value = null

  try {
    const page = await listMyNotifications({ cursor: nextCursor.value })

    if (current === generation) {
      items.value = [...items.value, ...page.data]
      nextCursor.value = page.meta.next_cursor
    }
  } catch (err) {
    actionError.value = problemDetail(err) ?? t('core.notifications.errors.unexpected')
  } finally {
    loadingMore.value = false
  }
}

async function markRead(notification: AppNotification): Promise<boolean> {
  actionError.value = null

  try {
    const updated = await markNotificationRead(notification.public_id)

    items.value = items.value.map((item) => (item.public_id === updated.public_id ? updated : item))
    await refreshUnreadNotificationCount()

    return true
  } catch (err) {
    actionError.value = problemDetail(err) ?? t('core.notifications.errors.unexpected')

    return false
  }
}

async function markAll(): Promise<void> {
  actionError.value = null
  statusMessage.value = ''

  try {
    const updated = await markAllNotificationsRead()

    await load()
    statusMessage.value = t('core.notifications.markedAll', { count: updated })
  } catch (err) {
    actionError.value = problemDetail(err) ?? t('core.notifications.errors.unexpected')
  }
}

/** Solo rutas de la propia aplicación: un enlace externo o con esquema no se sigue. */
function internalLink(link: string | null): string | null {
  return link !== null && link.startsWith('/') && !link.startsWith('//') ? link : null
}

async function open(notification: AppNotification, link: string): Promise<void> {
  if (notification.read_at === null) {
    await markRead(notification)
  }

  await router.push(link)
}

onMounted(load)

watch(
  () => i18n.global.locale.value,
  () => {
    statusMessage.value = ''
    void load()
  },
)
</script>

<template>
  <div class="mx-auto flex max-w-3xl flex-col gap-4 px-4 py-6">
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div>
        <h1 class="text-lg font-semibold">{{ t('core.notifications.title') }}</h1>
        <RouterLink
          :to="{ name: 'core-notification-preferences' }"
          class="inline-flex min-h-11 items-center text-sm underline underline-offset-4"
        >
          {{ t('core.notifications.preferencesLink') }}
        </RouterLink>
      </div>
      <Button
        v-if="items.length > 0"
        type="button"
        variant="outline"
        data-action="mark-all"
        :disabled="!hasUnread"
        @click="markAll"
      >
        {{ t('core.notifications.markAll') }}
      </Button>
    </div>

    <p role="status" class="text-muted-foreground text-sm empty:hidden">{{ statusMessage }}</p>
    <p v-if="actionError" role="alert" class="text-destructive text-sm">{{ actionError }}</p>

    <LoadingState v-if="loading" />
    <ErrorState v-else-if="loadError" :state="loadError" @retry="load" />
    <EmptyState
      v-else-if="items.length === 0"
      :icon="BellOff"
      :title="t('core.notifications.empty.title')"
      :text="t('core.notifications.empty.text')"
    />

    <template v-else>
      <ul class="flex flex-col gap-3">
        <li
          v-for="item in items"
          :key="item.public_id"
          :data-notification="item.public_id"
          class="border-border flex flex-col gap-2 rounded-md border p-4"
        >
          <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-sm font-semibold break-words">{{ item.title }}</h2>
            <Badge v-if="item.read_at === null">{{ t('core.notifications.unread') }}</Badge>
          </div>
          <p class="text-sm break-words whitespace-pre-line">{{ item.body }}</p>
          <p class="text-muted-foreground text-xs">{{ formatDateTime(item.created_at) }}</p>
          <div v-if="internalLink(item.link) || item.read_at === null" class="flex flex-wrap gap-2">
            <Button v-if="internalLink(item.link)" as-child variant="outline" size="sm">
              <a
                :href="internalLink(item.link) as string"
                data-action="open"
                :aria-label="t('core.notifications.openFor', { title: item.title })"
                @click.prevent="open(item, internalLink(item.link) as string)"
              >
                {{ t('core.notifications.open') }}
              </a>
            </Button>
            <Button
              v-if="item.read_at === null"
              type="button"
              variant="ghost"
              size="sm"
              data-action="mark-read"
              :aria-label="t('core.notifications.markReadFor', { title: item.title })"
              @click="markRead(item)"
            >
              {{ t('core.notifications.markRead') }}
            </Button>
          </div>
        </li>
      </ul>

      <Button
        v-if="nextCursor !== null"
        type="button"
        variant="outline"
        class="self-center"
        data-action="load-more"
        :aria-busy="loadingMore ? 'true' : undefined"
        @click="loadMore"
      >
        {{ t('core.notifications.loadMore') }}
      </Button>
    </template>
  </div>
</template>
