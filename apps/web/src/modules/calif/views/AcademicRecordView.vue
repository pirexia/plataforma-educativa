<script setup lang="ts">
/**
 * `/evaluacion/alumnos/:id` (`interfaz-1.16-d.md §7`, `REQ-CALIF-001`, `1.16-d2`): historial académico, **solo lectura**.
 * Una petición de historial por apertura (deja una fila `read`, `IU-2`), sin sondeo ni recarga al recuperar el foco. Por
 * defecto, todos los cursos: el selector de la barra no lo filtra; solo ante `422 view_too_large` se pide elegir un curso.
 * El nombre del alumno sale de `GET /students/{id}` si hay `alumno.leer`; nada de él va en la URL ni en el título (`IU-3`).
 */
import { computed, ref, shallowRef, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useAcademicYear } from '@/academic-year'
import {
  DataTable,
  useDataTableFormatters,
  type DataTableColumn,
  type DataTableLocalFetcher,
} from '@/data-table'
import { useT } from '@/i18n'
import ErrorState from '@/layouts/components/ErrorState.vue'
import LoadingState from '@/layouts/components/LoadingState.vue'
import { resolveErrorState, type ShellErrorState } from '@/layouts/errorState'
import { getStudent } from '@/modules/alum/api'
import { getAcademicRecord } from '../api'
import { localized } from '../composables/gradeValues'
import { fieldErrors, problemStatus } from '../composables/problem'
import { usePermissions } from '../composables/usePermissions'
import type { AcademicRecord, AcademicRecordGrade } from '../types'

const t = useT()
const { locale } = useI18n()
const route = useRoute()
const { can } = usePermissions()
const { formatDateTime } = useDataTableFormatters()
const { options: years } = useAcademicYear()

const studentId = computed(() => String(route.params.id ?? ''))
const studentName = ref('')
const record = shallowRef<AcademicRecord | null>(null)
const loading = ref(false)
const error = shallowRef<ShellErrorState | null>(null)
/** Mensaje del servidor de un `422 view_too_large`: hay que elegir un curso. */
const tooLarge = ref('')
const chosenYear = ref('')

let sequence = 0

async function load(): Promise<void> {
  const current = ++sequence

  record.value = null
  error.value = null

  if (!can('calificacion.leer')) {
    error.value = { kind: 'forbidden' }

    return
  }

  loading.value = true

  try {
    const next = await getAcademicRecord(studentId.value, chosenYear.value || undefined)

    if (current === sequence) record.value = next
  } catch (err) {
    if (current !== sequence) return

    const messages = problemStatus(err) === 422 ? fieldErrors(err).academic_year : undefined

    if (messages) tooLarge.value = messages.join(' ')
    else error.value = resolveErrorState(err)
  } finally {
    if (current === sequence) loading.value = false
  }
}

async function loadName(id: string): Promise<void> {
  if (!can('alumno.leer')) return

  try {
    const student = await getStudent(id)

    if (id === studentId.value) studentName.value = student.display_name
  } catch {
    // Sin nombre se deja el título genérico; el historial decide si hay algo que ver.
  }
}

watch(
  studentId,
  (id) => {
    studentName.value = ''
    tooLarge.value = ''
    chosenYear.value = ''

    if (!id) return

    void loadName(id)
    void load()
  },
  { immediate: true },
)

function selectYear(event: Event): void {
  chosenYear.value = (event.target as HTMLSelectElement).value

  if (chosenYear.value) void load()
}

/** El orden es el del servidor: el curso más reciente primero y, en él, por período. */
const sections = computed(() =>
  (record.value?.academic_years ?? []).map((year) => ({
    id: year.academic_year,
    code: year.academic_year_code,
    evaluations: year.enrollments.flatMap((enrollment) =>
      enrollment.evaluations.map((evaluation) => {
        const fetcher: DataTableLocalFetcher<AcademicRecordGrade> = async () => ({
          data: evaluation.grades,
        })

        return {
          ...evaluation,
          key: `${enrollment.enrollment}:${evaluation.group_evaluation}`,
          fetcher,
        }
      }),
    ),
  })),
)

function heading(period: string, group: string | null): string {
  return group === null ? period : t('calif.record.evaluation', { period, group })
}

function gradeText(row: AcademicRecordGrade): string | null {
  return localized(row.value, locale.value) || (row.scale_value ? row.label : null)
}

function resultText(row: AcademicRecordGrade): string | null {
  const passing =
    row.is_passing === null
      ? null
      : t(row.is_passing ? 'calif.grading.passing' : 'calif.grading.failing')
  // En la escala cualitativa la etiqueta ya es la calificación.
  const parts = [row.scale_value ? null : row.label, passing].filter(Boolean)

  return parts.length > 0 ? parts.join(' · ') : null
}

const columns = computed<DataTableColumn<AcademicRecordGrade>[]>(() => [
  {
    id: 'subject',
    headerKey: 'calif.record.columns.subject',
    rowHeader: true,
    hideable: false,
    card: 'title',
    value: (row) => row.subject_name,
  },
  { id: 'grade', headerKey: 'calif.record.columns.grade', card: 'field', value: gradeText },
  { id: 'result', headerKey: 'calif.record.columns.result', card: 'field', value: resultText },
  {
    id: 'comment',
    headerKey: 'calif.record.columns.comment',
    card: 'field',
    value: (row) => row.comment,
  },
  {
    id: 'status',
    headerKey: 'calif.record.columns.status',
    card: 'field',
    value: (row) => t(`calif.record.status.${row.status}`),
  },
])

const rowKey = (row: AcademicRecordGrade): string => row.subject
</script>

<template>
  <div class="mx-auto flex max-w-4xl flex-col gap-6 px-4 py-6">
    <header class="flex flex-col gap-2">
      <h1 class="text-lg font-semibold wrap-anywhere">
        {{
          studentName ? t('calif.record.titleFor', { name: studentName }) : t('calif.record.title')
        }}
      </h1>
      <p v-if="!can('curso_historico.leer')" class="text-muted-foreground text-sm">
        {{ t('calif.record.closedYears') }}
      </p>
    </header>

    <div v-if="tooLarge" class="flex flex-col gap-2">
      <p role="alert" class="text-destructive text-sm">{{ tooLarge }}</p>
      <div class="flex flex-wrap items-center gap-2">
        <label for="calif-record-year" class="text-sm font-medium">
          {{ t('calif.record.yearFilter') }}
        </label>
        <select
          id="calif-record-year"
          :value="chosenYear"
          class="border-input bg-background focus-visible:ring-ring/50 h-8 rounded-lg border px-2 text-sm focus-visible:ring-3 [@media(any-pointer:coarse)]:min-h-11"
          @change="selectYear"
        >
          <option value="" disabled>{{ t('calif.record.chooseYear') }}</option>
          <option v-for="year in years" :key="year.public_id" :value="year.public_id">
            {{ year.code }}
          </option>
        </select>
      </div>
    </div>

    <LoadingState v-if="loading" />
    <ErrorState v-else-if="error" :state="error" @retry="load" />
    <template v-else-if="record">
      <p v-if="sections.length === 0" data-slot="calif-record-empty" class="text-sm">
        {{ t('calif.record.empty') }}
      </p>
      <section
        v-for="year in sections"
        :key="year.id"
        :aria-labelledby="`calif-record-${year.id}`"
        class="flex flex-col gap-4"
      >
        <h2 :id="`calif-record-${year.id}`" class="text-base font-semibold">
          {{ t('calif.record.year', { code: year.code }) }}
        </h2>
        <div v-for="item in year.evaluations" :key="item.key" class="flex flex-col gap-2">
          <h3 class="text-sm font-semibold wrap-anywhere">
            {{ heading(item.evaluation_period_name, item.group_name) }}
          </h3>
          <p v-if="item.published_at !== undefined" class="text-muted-foreground text-sm">
            {{
              item.published_at
                ? t('calif.evaluations.publishedOn', { date: formatDateTime(item.published_at) })
                : t('calif.evaluations.unpublished')
            }}
          </p>
          <DataTable
            table-id="calif.record"
            :caption="
              t('calif.record.caption', {
                evaluation: heading(item.evaluation_period_name, item.group_name),
                code: year.code,
              })
            "
            :columns="columns"
            mode="local"
            :fetcher="item.fetcher"
            :row-key="rowKey"
            hide-single-page-footer
            :empty-title="t('calif.record.empty')"
            :card-heading-level="4"
          />
        </div>
      </section>
    </template>
  </div>
</template>
