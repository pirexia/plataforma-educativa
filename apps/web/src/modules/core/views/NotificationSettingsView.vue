<script setup lang="ts">
/**
 * `/administracion/avisos` (`docs/modulos/REQ-COM/funcional.md §8`, REQ-CORE-007, 1.19a-2;
 * `configuracion_avisos.actualizar`): remitente, dirección de respuesta y valores por defecto del centro para quien no ha
 * elegido. Solo se envían las claves modificadas; `defaults` sustituye al conjunto entero (`api.md §1.1.1`).
 * La validación decisiva es del servidor (`INV-010`).
 */
import { computed, onMounted, ref } from 'vue'
import { useT } from '@/i18n'
import { Button } from '@/components/ui/button'
import ErrorState from '@/layouts/components/ErrorState.vue'
import LoadingState from '@/layouts/components/LoadingState.vue'
import { resolveErrorState } from '@/layouts/errorState'
import { getNotificationSettings, putNotificationSettings } from '../api'
import NotificationMatrix from '../components/NotificationMatrix.vue'
import SettingsField from '../components/SettingsField.vue'
import { problemDetail, problemFieldErrors } from '../composables/problem'
import { cellKey, cellsToSave } from '../notificationCells'
import type { NotificationSettings, NotificationSettingsPayload } from '../types'

const t = useT()

const loaded = ref<NotificationSettings | null>(null)
const senderName = ref('')
const replyTo = ref('')
const values = ref<Record<string, boolean>>({})
const loading = ref(true)
const loadError = ref<ReturnType<typeof resolveErrorState>>(null)
const saving = ref(false)
const statusMessage = ref('')
const generalError = ref<string | null>(null)
const fieldErrors = ref<Record<string, string[]>>({})

function apply(settings: NotificationSettings): void {
  loaded.value = settings
  senderName.value = settings.sender_name ?? ''
  replyTo.value = settings.reply_to ?? ''
  values.value = Object.fromEntries(settings.defaults.map((cell) => [cellKey(cell), cell.enabled]))
}

const payload = computed<NotificationSettingsPayload>(() => {
  const settings = loaded.value
  const body: NotificationSettingsPayload = {}

  if (settings === null) {
    return body
  }

  if (senderName.value.trim() !== (settings.sender_name ?? '')) {
    body.sender_name = senderName.value.trim() || null
  }

  if (replyTo.value.trim() !== (settings.reply_to ?? '')) {
    body.reply_to = replyTo.value.trim() || null
  }

  if (settings.defaults.some((cell) => values.value[cellKey(cell)] !== cell.enabled)) {
    body.defaults = cellsToSave(settings.defaults, values.value, 'centro')
  }

  return body
})

const changed = computed(() => Object.keys(payload.value).length > 0)

async function load(): Promise<void> {
  loading.value = true
  loadError.value = null

  try {
    apply(await getNotificationSettings())
  } catch (err) {
    loadError.value = resolveErrorState(err)
  } finally {
    loading.value = false
  }
}

async function submit(): Promise<void> {
  saving.value = true
  statusMessage.value = ''
  generalError.value = null
  fieldErrors.value = {}

  try {
    apply(await putNotificationSettings(payload.value))
    statusMessage.value = t('core.notificationSettings.saved')
  } catch (err) {
    const errors = problemFieldErrors(err)
    const { sender_name: sender, reply_to: reply, ...rest } = errors
    const general = Object.values(rest).flat()

    fieldErrors.value = {
      ...(sender ? { sender_name: sender } : {}),
      ...(reply ? { reply_to: reply } : {}),
    }
    generalError.value =
      general.length > 0
        ? [...new Set(general)].join(' ')
        : Object.keys(errors).length > 0
          ? null
          : (problemDetail(err) ?? t('core.notifications.errors.unexpected'))
  } finally {
    saving.value = false
  }
}

function onChange(key: string, enabled: boolean): void {
  values.value = { ...values.value, [key]: enabled }
  statusMessage.value = ''
}

onMounted(load)
</script>

<template>
  <div class="mx-auto flex max-w-3xl flex-col gap-4 px-4 py-6">
    <div>
      <h1 class="text-lg font-semibold">{{ t('core.notificationSettings.title') }}</h1>
      <p class="text-muted-foreground text-sm">{{ t('core.notificationSettings.intro') }}</p>
    </div>

    <LoadingState v-if="loading" />
    <ErrorState v-else-if="loadError" :state="loadError" @retry="load" />

    <form v-else-if="loaded" class="flex flex-col gap-4" novalidate @submit.prevent="submit">
      <SettingsField
        id="notification-sender-name"
        v-model="senderName"
        :label="t('core.notificationSettings.senderName')"
        :hint="t('core.notificationSettings.senderNameHint', { name: loaded.default_sender_name })"
        :placeholder="loaded.default_sender_name"
        :errors="fieldErrors.sender_name"
      />
      <SettingsField
        id="notification-reply-to"
        v-model="replyTo"
        type="email"
        :label="t('core.notificationSettings.replyTo')"
        :hint="t('core.notificationSettings.replyToHint')"
        :errors="fieldErrors.reply_to"
      />

      <div class="flex flex-col gap-2">
        <h2 class="text-base font-semibold">{{ t('core.notificationSettings.defaultsTitle') }}</h2>
        <p class="text-muted-foreground text-sm">
          {{ t('core.notificationSettings.defaultsHint') }}
        </p>
        <NotificationMatrix
          id-prefix="default"
          :cells="loaded.defaults"
          :values="values"
          @change="onChange"
        />
      </div>

      <p v-if="generalError" role="alert" class="text-destructive text-sm">{{ generalError }}</p>
      <p role="status" class="text-sm empty:hidden">{{ statusMessage }}</p>

      <Button type="submit" class="self-start" data-action="save" :disabled="saving || !changed">
        {{ t('core.notificationSettings.save') }}
      </Button>
    </form>
  </div>
</template>
