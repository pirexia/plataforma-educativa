<script setup lang="ts">
/**
 * `/asistencia/ajustes` (`asistencia.md §9.1`, `RN-ACAD-190`, `-193`; `REQ-ACAD-003`, `1.13-b` T3): umbral de faltas sin justificar
 * que dispara una alerta. Entero de 1 a 999; vacío = sin alertas. Cambiarlo no recalcula ni borra alertas existentes. Se muestra
 * con `configuracion_asistencia.leer`; «Guardar» solo con `configuracion_asistencia.actualizar`. La validación del cliente es una
 * ayuda: el servidor decide (`422 threshold_invalid`, `INV-010`).
 */
import { computed, onMounted, ref } from 'vue'
import { useT } from '@/i18n'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import ErrorState from '@/layouts/components/ErrorState.vue'
import LoadingState from '@/layouts/components/LoadingState.vue'
import { getSettings, putSettings } from '../api'
import { problemDetail } from '../composables/problem'
import { useLoad } from '../composables/useLoad'
import { usePermissions } from '../composables/usePermissions'

const t = useT()
const { can } = usePermissions()
const canEdit = computed(() => can('configuracion_asistencia.actualizar'))

const { data: settings, loading, error, load } = useLoad(() => getSettings())

const value = ref('')
const saving = ref(false)
const message = ref('')
const failed = ref(false)

const parsed = computed<number | null | undefined>(() => {
  const text = value.value.trim()

  if (text === '') return null

  return /^\d+$/.test(text) && Number(text) >= 1 && Number(text) <= 999 ? Number(text) : undefined
})
const invalid = computed(() => parsed.value === undefined)

function show(threshold: number | null): void {
  value.value = threshold === null ? '' : String(threshold)
}

async function save(): Promise<void> {
  if (saving.value || invalid.value || !canEdit.value) return

  saving.value = true
  failed.value = false

  try {
    const next = await putSettings(parsed.value ?? null)

    settings.value = next
    show(next.unjustified_absence_threshold)
    message.value = t('asistencia.settings.saved')
  } catch (err) {
    failed.value = true
    message.value = problemDetail(err) ?? t('asistencia.settings.saveError')
  } finally {
    saving.value = false
  }
}

onMounted(async () => {
  await load()

  if (settings.value) show(settings.value.unjustified_absence_threshold)
})
</script>

<template>
  <div class="mx-auto flex max-w-xl flex-col gap-4 px-4 py-6">
    <h1 class="text-lg font-semibold">{{ t('asistencia.settings.title') }}</h1>

    <LoadingState v-if="loading" />
    <ErrorState v-else-if="error" :state="error" @retry="load" />
    <form v-else class="flex flex-col gap-3" @submit.prevent="save">
      <div class="flex flex-col gap-1">
        <Label for="asistencia-threshold">{{ t('asistencia.settings.threshold') }}</Label>
        <Input
          id="asistencia-threshold"
          v-model="value"
          type="text"
          inputmode="numeric"
          class="w-40"
          :readonly="!canEdit"
          :aria-invalid="invalid ? 'true' : undefined"
          aria-describedby="asistencia-threshold-help"
        />
        <p
          id="asistencia-threshold-help"
          class="text-sm"
          :class="invalid ? 'text-destructive' : 'text-muted-foreground'"
        >
          {{ invalid ? t('asistencia.settings.invalid') : t('asistencia.settings.help') }}
        </p>
      </div>
      <p class="text-muted-foreground text-sm">{{ t('asistencia.settings.noRecalc') }}</p>
      <div v-if="canEdit">
        <Button
          type="submit"
          :disabled="saving || invalid"
          class="[@media(any-pointer:coarse)]:min-h-11"
        >
          {{ saving ? t('asistencia.settings.saving') : t('asistencia.settings.save') }}
        </Button>
      </div>
      <p
        data-testid="attendance-settings-message"
        class="min-h-5 text-sm"
        :class="failed ? 'text-destructive' : ''"
        :role="failed ? 'alert' : 'status'"
        aria-live="polite"
      >
        {{ message }}
      </p>
    </form>
  </div>
</template>
