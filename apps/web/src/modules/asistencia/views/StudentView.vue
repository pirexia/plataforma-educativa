<script setup lang="ts">
/**
 * `/asistencia/alumno/:enrollment` (`asistencia.md §9.1`, `RN-ACAD-184`, `-185`, `-188`; `REQ-ACAD-003`, `1.13-b` T3): marcas de una
 * matrícula (`-date`, paginadas) y, con `asistencia.aprobar`, justificación de un intervalo (máximo 31 días, `Idempotency-Key`) y
 * retirada de la justificación de una marca. Sin motivo, texto ni fichero (`OPEN-ACAD-48`). La matrícula va en la ruta por su
 * `public_id`; el nombre del alumno no va en la URL ni en el título: se lee de la matrícula si el usuario puede (`matricula.leer`).
 * Sin lectura al montar más allá de la tabla (sin sondeo). La interfaz oculta lo que el permiso no da; el servidor decide.
 */
import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { Check, Clock, CircleAlert, X } from '@lucide/vue'
import { useT } from '@/i18n'
import {
  DataTable,
  useDataTableFormatters,
  type DataTableColumn,
  type DataTableFetcher,
} from '@/data-table'
import { ulid } from '@/lib/ulid'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { getEnrollment } from '@/modules/alum/api'
import { createJustification, listMarks, retractJustification } from '../api'
import { inclusiveDays } from '../composables/dateRange'
import { problemDetail } from '../composables/problem'
import { usePermissions } from '../composables/usePermissions'
import type { MarkEntry } from '../types'

const MAX_DAYS = 31

const t = useT()
const route = useRoute()
const { can } = usePermissions()
const { formatDate } = useDataTableFormatters()

const enrollment = String(route.params.enrollment ?? '')
const queryText = (key: string): string =>
  typeof route.query[key] === 'string' ? (route.query[key] as string) : ''

const group = queryText('group')
const from = ref(queryText('from'))
const to = ref(queryText('to'))
const tableKey = ref(0)
const studentName = ref<string | null>(null)
const message = ref('')
const failed = ref(false)
const busy = ref(false)
// La misma `Idempotency-Key` en cada reintento del mismo cuerpo (doble toque, error de red); se renueva al cambiar el cuerpo.
const attempt = ref<{ key: string; fingerprint: string } | null>(null)

/** Vuelve al informe con el mismo grupo e intervalo (ids y fechas, nunca nombres). */
const backQuery = computed(() => ({
  ...(group ? { group } : {}),
  ...(from.value ? { from: from.value } : {}),
  ...(to.value ? { to: to.value } : {}),
}))

const canApprove = computed(() => can('asistencia.aprobar'))
const rangeInvalid = computed(
  () =>
    from.value !== '' &&
    to.value !== '' &&
    (to.value < from.value || inclusiveDays(from.value, to.value) > MAX_DAYS),
)

const fetchMarks: DataTableFetcher<MarkEntry> = (query) =>
  listMarks({
    enrollment,
    from: from.value || undefined,
    to: to.value || undefined,
    page: query.page,
    per_page: query.per_page,
  })

function classLabel(row: MarkEntry): string {
  if (row.kind === 'diaria') return t('asistencia.student.daily')

  const slot = row.timetable_session
    ? `${row.timetable_session.starts_at}–${row.timetable_session.ends_at}`
    : ''

  return [slot, row.subject?.code ?? ''].filter(Boolean).join(' · ')
}

const columns = computed<DataTableColumn<MarkEntry>[]>(() => [
  {
    id: 'date',
    headerKey: 'asistencia.student.columns.date',
    rowHeader: true,
    hideable: false,
    value: (r) => formatDate(r.date),
    card: 'title',
  },
  { id: 'class', headerKey: 'asistencia.student.columns.class', value: classLabel, card: 'field' },
  { id: 'type', headerKey: 'asistencia.student.columns.type', card: 'field' },
  { id: 'justified', headerKey: 'asistencia.student.columns.justified', card: 'field' },
  ...(canApprove.value
    ? [
        {
          id: 'actions',
          headerKey: 'asistencia.student.columns.actions',
          hideable: false,
          card: 'field' as const,
        },
      ]
    : []),
])

function typeLabel(type: string): string {
  const key = `asistencia.roll.type.${type}`
  const label = t(key)

  return label === key ? type : label
}

async function justify(): Promise<void> {
  if (busy.value || rangeInvalid.value || !from.value || !to.value) return

  busy.value = true
  failed.value = false

  try {
    const payload = { enrollment, from: from.value, to: to.value }
    const fingerprint = JSON.stringify(payload)

    if (attempt.value === null || attempt.value.fingerprint !== fingerprint) {
      attempt.value = { key: ulid(), fingerprint }
    }

    const result = await createJustification(payload, attempt.value.key)

    attempt.value = null

    message.value = t('asistencia.student.justified', { count: result.justified }, result.justified)
    tableKey.value += 1
  } catch (err) {
    failed.value = true
    message.value = problemDetail(err) ?? t('asistencia.student.justifyError')
  } finally {
    busy.value = false
  }
}

async function retract(row: MarkEntry): Promise<void> {
  if (busy.value) return

  busy.value = true
  failed.value = false

  try {
    await retractJustification(row.public_id)
    message.value = t('asistencia.student.retracted')
    tableKey.value += 1
  } catch (err) {
    failed.value = true
    message.value = problemDetail(err) ?? t('asistencia.student.retractError')
  } finally {
    busy.value = false
  }
}

onMounted(async () => {
  if (!can('matricula.leer')) return

  try {
    studentName.value = (await getEnrollment(enrollment)).student.display_name
  } catch {
    // El nombre es solo una ayuda: sin él se muestra el título genérico.
  }
})
</script>

<template>
  <div class="mx-auto flex max-w-4xl flex-col gap-4 px-4 py-6">
    <RouterLink
      :to="{
        name: 'attendance-group-report',
        query: backQuery,
      }"
      class="text-primary-on-background inline-flex min-h-11 items-center text-sm underline underline-offset-4"
    >
      {{ t('asistencia.student.back') }}
    </RouterLink>
    <h1 class="text-lg font-semibold">
      {{
        studentName
          ? t('asistencia.student.titleNamed', { name: studentName })
          : t('asistencia.student.title')
      }}
    </h1>

    <div class="flex flex-wrap items-end gap-3">
      <div class="flex flex-col gap-1">
        <Label for="asistencia-student-from">{{ t('asistencia.student.from') }}</Label>
        <Input
          id="asistencia-student-from"
          v-model="from"
          type="date"
          class="w-44"
          @change="tableKey += 1"
        />
      </div>
      <div class="flex flex-col gap-1">
        <Label for="asistencia-student-to">{{ t('asistencia.student.to') }}</Label>
        <Input
          id="asistencia-student-to"
          v-model="to"
          type="date"
          class="w-44"
          :aria-invalid="rangeInvalid ? 'true' : undefined"
          :aria-describedby="rangeInvalid ? 'asistencia-student-range' : undefined"
          @change="tableKey += 1"
        />
      </div>
      <Button
        v-if="canApprove"
        type="button"
        :disabled="busy || rangeInvalid || !from || !to"
        class="[@media(any-pointer:coarse)]:min-h-11"
        @click="justify"
      >
        {{ t('asistencia.student.justify') }}
      </Button>
    </div>
    <p v-if="canApprove" class="text-muted-foreground text-sm">
      {{ t('asistencia.student.justifyHelp', { max: MAX_DAYS }) }}
    </p>
    <p v-if="rangeInvalid" id="asistencia-student-range" class="text-destructive text-sm">
      {{ t('asistencia.student.rangeInvalid', { max: MAX_DAYS }) }}
    </p>
    <p
      data-testid="attendance-student-message"
      class="min-h-5 text-sm"
      :class="failed ? 'text-destructive' : ''"
      :role="failed ? 'alert' : 'status'"
      aria-live="polite"
    >
      {{ message }}
    </p>

    <DataTable
      :key="tableKey"
      table-id="asistencia.student_marks"
      :caption="t('asistencia.student.caption')"
      :columns="columns"
      mode="page"
      :fetcher="fetchMarks"
      :empty-title="t('asistencia.student.empty')"
      :card-heading-level="2"
    >
      <template #cell-type="{ row }">
        <span class="inline-flex items-center gap-1">
          <X v-if="row.type === 'falta'" class="size-4" aria-hidden="true" />
          <Clock v-else-if="row.type === 'retraso'" class="size-4" aria-hidden="true" />
          <CircleAlert v-else class="size-4" aria-hidden="true" />
          {{ typeLabel(row.type) }}
        </span>
      </template>
      <template #cell-justified="{ row }">
        <span class="inline-flex items-center gap-1">
          <Check v-if="row.justified" class="size-4" aria-hidden="true" />
          {{
            row.justified
              ? t('asistencia.student.isJustified')
              : t('asistencia.student.notJustified')
          }}
        </span>
      </template>
      <template #cell-actions="{ row }">
        <Button
          v-if="row.justified"
          type="button"
          size="sm"
          variant="outline"
          :disabled="busy"
          class="[@media(any-pointer:coarse)]:min-h-11"
          @click="retract(row)"
        >
          {{ t('asistencia.student.retract') }}
          <span class="sr-only">{{ formatDate(row.date) }}</span>
        </Button>
      </template>
    </DataTable>
  </div>
</template>
