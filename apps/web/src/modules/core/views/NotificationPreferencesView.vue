<script setup lang="ts">
/**
 * `/cuenta/avisos` (`docs/modulos/REQ-COM/funcional.md §3.2` punto 3, REQ-CORE-007, 1.19a-2): qué categorías llegan por
 * cada canal externo. Autoservicio por identidad. El aviso en la aplicación se crea siempre (`RN-COM-03`).
 */
import { computed, onMounted, ref } from 'vue'
import { useT } from '@/i18n'
import { Button } from '@/components/ui/button'
import ErrorState from '@/layouts/components/ErrorState.vue'
import LoadingState from '@/layouts/components/LoadingState.vue'
import { resolveErrorState } from '@/layouts/errorState'
import { getNotificationPreferences, putNotificationPreferences } from '../api'
import NotificationMatrix from '../components/NotificationMatrix.vue'
import { problemDetail, problemFieldErrors } from '../composables/problem'
import { cellKey, cellsToSave } from '../notificationCells'
import type { NotificationCell, NotificationPreference } from '../types'

const t = useT()

const loaded = ref<NotificationPreference[]>([])
const values = ref<Record<string, boolean>>({})
const loading = ref(true)
const loadError = ref<ReturnType<typeof resolveErrorState>>(null)
const saving = ref(false)
const statusMessage = ref('')
const saveError = ref<string | null>(null)

const changed = computed(() =>
  loaded.value.some((cell) => values.value[cellKey(cell)] !== cell.enabled),
)
const hasOwn = computed(() => loaded.value.some((cell) => cell.source === 'usuario'))

function apply(preferences: NotificationPreference[]): void {
  loaded.value = preferences
  values.value = Object.fromEntries(preferences.map((cell) => [cellKey(cell), cell.enabled]))
}

async function load(): Promise<void> {
  loading.value = true
  loadError.value = null

  try {
    apply(await getNotificationPreferences())
  } catch (err) {
    loadError.value = resolveErrorState(err)
  } finally {
    loading.value = false
  }
}

async function save(preferences: NotificationCell[], message: string): Promise<void> {
  saving.value = true
  saveError.value = null
  statusMessage.value = ''

  try {
    apply(await putNotificationPreferences(preferences))
    statusMessage.value = message
  } catch (err) {
    const messages = Object.values(problemFieldErrors(err)).flat()

    saveError.value =
      messages.length > 0
        ? [...new Set(messages)].join(' ')
        : (problemDetail(err) ?? t('core.notifications.errors.unexpected'))
  } finally {
    saving.value = false
  }
}

function submit(): void {
  void save(
    cellsToSave(loaded.value, values.value, 'usuario'),
    t('core.notificationPreferences.saved'),
  )
}

function reset(): void {
  void save([], t('core.notificationPreferences.restored'))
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
      <h1 class="text-lg font-semibold">{{ t('core.notificationPreferences.title') }}</h1>
      <p class="text-muted-foreground text-sm">{{ t('core.notificationPreferences.intro') }}</p>
      <p class="text-muted-foreground text-sm">
        {{ t('core.notificationPreferences.pushUnavailable') }}
      </p>
    </div>

    <LoadingState v-if="loading" />
    <ErrorState v-else-if="loadError" :state="loadError" @retry="load" />

    <form v-else class="flex flex-col gap-4" @submit.prevent="submit">
      <NotificationMatrix
        id-prefix="preference"
        :cells="loaded"
        :values="values"
        @change="onChange"
      />

      <p v-if="saveError" role="alert" class="text-destructive text-sm">{{ saveError }}</p>
      <p role="status" class="text-sm empty:hidden">{{ statusMessage }}</p>

      <div class="flex flex-wrap gap-2">
        <Button type="submit" data-action="save" :disabled="saving || !changed">
          {{ t('core.notificationPreferences.save') }}
        </Button>
        <Button
          type="button"
          variant="outline"
          data-action="reset"
          :disabled="saving || !hasOwn"
          @click="reset"
        >
          {{ t('core.notificationPreferences.reset') }}
        </Button>
      </div>
    </form>
  </div>
</template>
