<script setup lang="ts">
/**
 * `interfaz-1.16-d.md §4`, bloque «Períodos de evaluación»: listado (`IU-7`, `data-table` en modo `page`), alta, edición,
 * borrado, apertura de evaluaciones y publicación en bloque. Cada acción solo con su permiso y en un curso escribible
 * (`IU-1`, `IU-4`).
 */
import { computed, ref } from 'vue'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import { Button } from '@/components/ui/button'
import { useConfirm } from '@/components/useConfirm'
import { DataTable, type DataTableColumn, type DataTableFetcher } from '@/data-table'
import { useT } from '@/i18n'
import type { AcademicPeriod, EducationLevel } from '@/modules/acad/types'
import { deleteEvaluationPeriod, listEvaluationPeriods, publishPeriod } from '../api'
import { actionErrorText } from '../composables/problem'
import { usePermissions } from '../composables/usePermissions'
import type { EvaluationPeriod } from '../types'
import OpenEvaluationsDialog from './OpenEvaluationsDialog.vue'
import PeriodFormDialog from './PeriodFormDialog.vue'

const props = defineProps<{
  year: string
  writable: boolean
  levels: readonly EducationLevel[]
  academicPeriods: readonly AcademicPeriod[]
  canStructure: boolean
  missingPermission: string | null
}>()

const emit = defineEmits<{ 'go-to-scales': [] }>()

const t = useT()
const { can } = usePermissions()
const confirmation = useConfirm()

const canCreate = computed(() => can('configuracion_evaluacion.crear') && props.writable)
const canUpdate = computed(() => can('configuracion_evaluacion.actualizar') && props.writable)
const canDelete = computed(() => can('configuracion_evaluacion.eliminar') && props.writable)
const canOpen = computed(() => can('evaluacion.crear') && props.writable)
const canPublish = computed(() => can('evaluacion.publicar') && props.writable)
const hasActions = computed(
  () => canUpdate.value || canDelete.value || canOpen.value || canPublish.value,
)

const table = ref<{ refresh: () => Promise<void> } | null>(null)
const editing = ref<EvaluationPeriod | null>(null)
const formOpen = ref(false)
const opening = ref<EvaluationPeriod | null>(null)
const openOpen = ref(false)
const busy = ref(false)
const message = ref('')
const error = ref('')

function levelName(id: string | null): string {
  return props.levels.find((item) => item.public_id === id)?.name ?? t('calif.unavailableName')
}

function academicPeriodName(id: string | null): string {
  if (id === null) return ''

  return (
    props.academicPeriods.find((item) => item.public_id === id)?.name ?? t('calif.unavailableName')
  )
}

const columns = computed<DataTableColumn<EvaluationPeriod>[]>(() => [
  {
    id: 'name',
    headerKey: 'calif.periods.columns.name',
    rowHeader: true,
    hideable: false,
    card: 'title',
  },
  {
    id: 'level',
    headerKey: 'calif.periods.columns.level',
    value: (row) => levelName(row.education_level),
    card: 'subtitle',
  },
  {
    id: 'kind',
    headerKey: 'calif.periods.columns.kind',
    value: (row) => t(`calif.kind.${row.kind}`),
    card: 'field',
  },
  {
    id: 'academic_period',
    headerKey: 'calif.periods.columns.academicPeriod',
    value: (row) => academicPeriodName(row.academic_period),
    card: 'field',
  },
  { id: 'position', headerKey: 'calif.periods.columns.position', align: 'end', card: 'field' },
  ...(hasActions.value
    ? [
        {
          id: 'actions',
          headerKey: 'calif.periods.columns.actions',
          hideable: false,
          card: 'actions',
        } satisfies DataTableColumn<EvaluationPeriod>,
      ]
    : []),
])

const fetchPeriods: DataTableFetcher<EvaluationPeriod> = (query) =>
  listEvaluationPeriods({
    academic_year: props.year,
    page: query.page,
    per_page: query.per_page,
  })

function clear(): void {
  message.value = ''
  error.value = ''
}

async function done(key: string, params?: Record<string, unknown>): Promise<void> {
  message.value = t(key, params ?? {})
  await table.value?.refresh()
}

function startCreate(): void {
  clear()
  editing.value = null
  formOpen.value = true
}

function startEdit(period: EvaluationPeriod): void {
  clear()
  editing.value = period
  formOpen.value = true
}

function startOpen(period: EvaluationPeriod): void {
  clear()
  opening.value = period
  openOpen.value = true
}

async function remove(period: EvaluationPeriod): Promise<void> {
  clear()

  const confirmed = await confirmation.ask({
    title: t('calif.periods.confirmDelete.title', { name: period.name }),
    description: t('calif.periods.confirmDelete.description'),
    confirmLabel: t('calif.periods.confirmDelete.confirm', { name: period.name }),
    destructive: true,
  })

  if (!confirmed) return

  busy.value = true

  try {
    await deleteEvaluationPeriod(period.public_id)
    await done('calif.periods.flash.deleted')
  } catch (err) {
    error.value = actionErrorText(err, t)
  } finally {
    busy.value = false
  }
}

async function publishAll(period: EvaluationPeriod): Promise<void> {
  clear()

  const confirmed = await confirmation.ask({
    title: t('calif.periods.confirmPublish.title', { name: period.name }),
    description: t('calif.periods.confirmPublish.description'),
    confirmLabel: t('calif.periods.confirmPublish.confirm', { name: period.name }),
  })

  if (!confirmed) return

  busy.value = true

  try {
    const result = await publishPeriod(period.public_id)

    message.value = t('calif.periods.flash.published', {
      published: result.published,
      already: result.already_published,
      open: result.still_open,
    })

    if (result.not_validated > 0) {
      message.value += ` ${t('calif.periods.flash.notValidated', { count: result.not_validated })}`
    }
  } catch (err) {
    error.value = actionErrorText(err, t)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <section class="flex flex-col gap-3" aria-labelledby="calif-periods-title">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <h2 id="calif-periods-title" class="text-sm font-semibold">{{ t('calif.periods.title') }}</h2>
      <Button
        v-if="canCreate"
        type="button"
        size="sm"
        class="[@media(any-pointer:coarse)]:min-h-11"
        :disabled="missingPermission !== null"
        :aria-describedby="missingPermission ? 'calif-periods-missing' : undefined"
        @click="startCreate"
      >
        {{ t('calif.periods.new') }}
      </Button>
    </div>
    <p
      v-if="canCreate && missingPermission"
      id="calif-periods-missing"
      class="text-muted-foreground text-sm"
    >
      {{ t('calif.config.missingPermission', { permission: missingPermission }) }}
    </p>

    <p role="status" data-testid="calif-periods-message" class="text-sm">{{ message }}</p>
    <p v-if="error" role="alert" class="text-destructive text-sm">{{ error }}</p>

    <DataTable
      ref="table"
      table-id="calif.evaluation_periods"
      :caption="t('calif.periods.caption')"
      :columns="columns"
      mode="page"
      url-state
      :fetcher="fetchPeriods"
      :empty-title="t('calif.periods.empty')"
      :empty-action-label="
        canCreate && missingPermission === null ? t('calif.periods.new') : undefined
      "
      :card-heading-level="3"
      @empty-action="startCreate"
    >
      <template #cell-actions="{ row }">
        <div class="flex flex-wrap justify-end gap-2">
          <Button
            v-if="canOpen"
            type="button"
            variant="outline"
            size="sm"
            class="[@media(any-pointer:coarse)]:min-h-11"
            :aria-label="t('calif.periods.openFor', { name: row.name })"
            @click="startOpen(row)"
          >
            {{ t('calif.periods.open') }}
          </Button>
          <Button
            v-if="canPublish"
            type="button"
            variant="outline"
            size="sm"
            class="[@media(any-pointer:coarse)]:min-h-11"
            :disabled="busy"
            :aria-label="t('calif.periods.publishFor', { name: row.name })"
            @click="publishAll(row)"
          >
            {{ t('calif.periods.publish') }}
          </Button>
          <Button
            v-if="canUpdate"
            type="button"
            variant="outline"
            size="sm"
            class="[@media(any-pointer:coarse)]:min-h-11"
            :aria-label="t('calif.periods.editFor', { name: row.name })"
            @click="startEdit(row)"
          >
            {{ t('calif.periods.edit') }}
          </Button>
          <Button
            v-if="canDelete"
            type="button"
            variant="outline"
            size="sm"
            class="[@media(any-pointer:coarse)]:min-h-11"
            :disabled="busy"
            :aria-label="t('calif.periods.deleteFor', { name: row.name })"
            @click="remove(row)"
          >
            {{ t('calif.periods.delete') }}
          </Button>
        </div>
      </template>
    </DataTable>

    <PeriodFormDialog
      v-model:open="formOpen"
      :period="editing"
      :levels="levels"
      :academic-periods="academicPeriods"
      @saved="done(editing ? 'calif.periods.flash.updated' : 'calif.periods.flash.created')"
    />
    <OpenEvaluationsDialog
      v-model:open="openOpen"
      :period="opening"
      :year="year"
      :can-list-groups="canStructure"
      @opened="(count) => (message = t('calif.open.created', { count }))"
      @go-to-scales="
        () => {
          openOpen = false
          emit('go-to-scales')
        }
      "
    />
    <ConfirmDialog
      :open="confirmation.open.value"
      :request="confirmation.request.value"
      @confirm="confirmation.confirm"
      @cancel="confirmation.cancel"
    />
  </section>
</template>
