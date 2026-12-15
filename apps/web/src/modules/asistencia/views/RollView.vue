<script setup lang="ts">
/**
 * `/asistencia/pase?group=&date=&session=` (`asistencia.md §9.1`-`§9.2`, §2.3 F1; `REQ-ACAD-003`, `CA-ACAD-177`). Lista de
 * una clase con todo el grupo **presente por defecto**; solo se envían las excepciones (`RN-ACAD-166`). Una columna a 320 px,
 * un control de tres estados por alumno con texto e icono, contador `aria-live="polite"` y «Guardar» fijo al pie, solo con
 * `asistencia.crear` (pase nuevo) o `asistencia.actualizar` (pase existente) y curso escribible: la interfaz oculta, el
 * servidor decide (`INV-002`). Alta con `Idempotency-Key` estable por intento (`RN-ACAD-169`); corrección con `version`
 * (`RN-ACAD-170`). `409 roll_exists` abre el pase existente; `409` de versión recarga la versión vigente. Los datos de
 * menores no se persisten en el navegador (`§11.3`): solo estado de memoria; el título es fijo, nunca un nombre.
 */
import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { useT } from '@/i18n'
import { ApiError } from '@/api/client'
import { ulid } from '@/lib/ulid'
import { Button } from '@/components/ui/button'
import { isWritableStatus, loadSelectableYears, useAcademicYear } from '@/academic-year'
import ErrorState from '@/layouts/components/ErrorState.vue'
import LoadingState from '@/layouts/components/LoadingState.vue'
import { createAttendanceRoll, getAttendanceRoll, getDaySheet, updateAttendanceRoll } from '../api'
import MarkControl from '../components/MarkControl.vue'
import { problemDetail, problemEntry, problemStatus, isYearClosed } from '../composables/problem'
import { useLoad } from '../composables/useLoad'
import { usePermissions } from '../composables/usePermissions'
import { useRollForm } from '../composables/useRollForm'
import type { AttendanceRoll, DaySheetEntry } from '../types'

interface Loaded {
  entry: DaySheetEntry
  roll: AttendanceRoll | null
}

const t = useT()
const route = useRoute()
const { can } = usePermissions()
const { options } = useAcademicYear()

const group = String(route.query.group ?? '')
const date = String(route.query.date ?? '')
const session =
  typeof route.query.session === 'string' && route.query.session ? route.query.session : null

const form = useRollForm()
const notice = ref<string | null>(null)
const saveError = ref<string | null>(null)
const saving = ref(false)
const yearClosed = ref(false)
const attempt = ref<{ key: string; fingerprint: string } | null>(null)

/** La hoja del día y, si ya hay pase, su detalle (lista guardada y versión). */
const { data, loading, error, load } = useLoad<Loaded>(async () => {
  const sheet = await getDaySheet({ date, group: group || undefined })
  const entry =
    sheet.entries.find((candidate) =>
      session !== null
        ? candidate.timetable_session?.public_id === session
        : candidate.kind === 'diaria' && candidate.group?.public_id === group,
    ) ?? null

  if (entry === null) {
    throw new ApiError('not found', 404, null)
  }

  const roll = entry.roll === null ? null : await getAttendanceRoll(entry.roll.public_id)

  form.load(roll?.roster ?? entry.roster, roll?.marks ?? [])

  return { entry, roll }
})

async function showRoll(publicId: string): Promise<void> {
  const roll = await getAttendanceRoll(publicId)

  if (data.value) data.value = { entry: data.value.entry, roll }

  form.load(roll.roster ?? data.value?.entry.roster ?? [], roll.marks)
  attempt.value = null
}

const writableYear = computed(() => {
  if (yearClosed.value) return false

  const yearId = data.value?.roll?.academic_year.public_id
  const year = yearId
    ? options.value.find((candidate) => candidate.public_id === yearId)
    : (options.value.find(
        (c) => c.status === 'activo' && c.starts_on <= date && date <= c.ends_on,
      ) ?? options.value.find((c) => c.starts_on <= date && date <= c.ends_on))

  return year !== undefined && isWritableStatus(year.status)
})

const canSave = computed(
  () =>
    writableYear.value &&
    (data.value?.roll ? can('asistencia.actualizar') : can('asistencia.crear')),
)

const stateText = computed(() =>
  saving.value
    ? t('asistencia.roll.saving')
    : form.dirty.value || data.value?.roll === null
      ? t('asistencia.roll.dirty')
      : t('asistencia.roll.saved'),
)

const heading = computed(() => {
  const entry = data.value?.entry

  if (!entry) return t('asistencia.roll.title')

  if (entry.kind === 'diaria') return `${t('asistencia.day.daily')} · ${entry.group?.name ?? ''}`

  const slot = entry.timetable_session
    ? `${entry.timetable_session.starts_at}–${entry.timetable_session.ends_at}`
    : ''

  return `${slot} · ${entry.subject?.code ?? ''} · ${entry.group?.name ?? ''}`
})

async function save(): Promise<void> {
  if (!data.value || saving.value) return

  saving.value = true
  saveError.value = null
  notice.value = null

  try {
    const marks = form.marks.value
    const existing = data.value.roll
    let saved: AttendanceRoll

    if (existing) {
      saved = await updateAttendanceRoll(existing.public_id, { version: existing.version, marks })
    } else {
      // La misma `Idempotency-Key` en cada reintento del mismo cuerpo (doble toque, error de red).
      const payload = {
        group: data.value.entry.group?.public_id ?? group,
        date,
        timetable_session: data.value.entry.timetable_session?.public_id ?? null,
        marks,
      }
      const fingerprint = JSON.stringify(payload)

      if (attempt.value === null || attempt.value.fingerprint !== fingerprint) {
        attempt.value = { key: ulid(), fingerprint }
      }

      saved = await createAttendanceRoll(payload, attempt.value.key)
    }

    data.value = { entry: data.value.entry, roll: saved }
    form.load(saved.roster ?? form.roster.value, saved.marks)
    attempt.value = null
  } catch (err) {
    const exists = problemEntry(err, 'roll', 'roll_exists')
    const stale = problemEntry(err, 'version', 'roll_version_conflict')

    try {
      if (exists && typeof exists.params?.roll === 'string') {
        await showRoll(exists.params.roll)
        notice.value = t('asistencia.roll.existing')
      } else if (stale && data.value?.roll) {
        await showRoll(data.value.roll.public_id)
        notice.value = t('asistencia.roll.stale')
      } else if (isYearClosed(err)) {
        yearClosed.value = true
        saveError.value = problemDetail(err) ?? t('asistencia.roll.readOnly')
      } else {
        saveError.value =
          problemStatus(err) === null || problemStatus(err) === 0
            ? t('asistencia.roll.saveError')
            : (problemDetail(err) ?? t('asistencia.roll.saveError'))
      }
    } catch {
      saveError.value = t('asistencia.roll.saveError')
    }
  } finally {
    saving.value = false
  }
}

onMounted(() => {
  void loadSelectableYears()
  void load()
})
</script>

<template>
  <div class="mx-auto flex max-w-3xl flex-col gap-4 px-4 pt-6 pb-0">
    <RouterLink
      :to="{ name: 'attendance-day', query: { date, ...(group ? { group } : {}) } }"
      class="text-primary-on-background inline-flex min-h-11 items-center underline underline-offset-4"
    >
      {{ t('asistencia.roll.back') }}
    </RouterLink>

    <h1 class="text-lg font-semibold">{{ heading }}</h1>

    <LoadingState v-if="loading" />
    <ErrorState v-else-if="error" :state="error" @retry="load" />
    <template v-else-if="data">
      <p v-if="notice" role="status" class="border-border rounded-md border p-3 text-sm">
        {{ notice }}
      </p>
      <p
        v-if="saveError"
        role="alert"
        class="text-destructive border-destructive rounded-md border p-3 text-sm"
      >
        {{ saveError }}
      </p>
      <p v-if="!writableYear && yearClosed" class="text-muted-foreground text-sm">
        {{ t('asistencia.roll.readOnly') }}
      </p>

      <p v-if="form.roster.value.length === 0" class="text-muted-foreground text-sm">
        {{ t('asistencia.roll.empty') }}
      </p>
      <ul v-else class="flex flex-col gap-3">
        <li
          v-for="(student, index) in form.roster.value"
          :key="student.enrollment"
          class="border-border flex flex-col gap-2 rounded-md border p-3"
        >
          <span class="font-medium">{{ student.name }}</span>
          <MarkControl
            :id="`mark-${index}`"
            :name="student.name"
            :model-value="form.states.value[student.enrollment] ?? 'presente'"
            :disabled="!canSave"
            @update:model-value="form.set(student.enrollment, $event)"
          />
        </li>
      </ul>

      <div
        class="border-border bg-background sticky bottom-0 z-10 -mx-4 flex items-center justify-between gap-3 border-t px-4 py-3"
      >
        <div class="flex min-w-0 flex-col text-sm">
          <span aria-live="polite" data-testid="attendance-counter">
            {{
              t('asistencia.roll.counter', {
                absences: form.absences.value,
                lates: form.lates.value,
              })
            }}
          </span>
          <span class="text-muted-foreground" role="status" data-testid="attendance-state">{{
            stateText
          }}</span>
        </div>
        <Button
          v-if="canSave"
          type="button"
          class="min-h-11 min-w-11"
          :disabled="saving"
          @click="save"
        >
          {{ t('asistencia.roll.save') }}
        </Button>
      </div>
    </template>
  </div>
</template>
