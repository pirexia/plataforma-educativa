<script setup lang="ts">
/**
 * `/evaluacion/grupos` (`interfaz-1.16-d.md §5`, `REQ-CALIF-001`, `1.16-d1`): evaluaciones de grupo del curso. El servidor
 * ya limita las filas al ámbito. «Cerrar» y «Reabrir» exigen `evaluacion.aprobar` **y** `can_approve`; «Publicar»,
 * `evaluacion.publicar`; todas, un curso escribible (`IU-1`, `IU-4`). La fila se actualiza con la respuesta, sin recargar
 * la lista. El nombre enlaza a la rejilla (`calif-grading`).
 */
import { computed, ref, shallowRef, watch } from 'vue'
import { useRouter } from 'vue-router'
import { CircleCheck, Lock, TriangleAlert } from '@lucide/vue'
import { useAcademicYear } from '@/academic-year'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import {
  DataTable,
  useDataTableFormatters,
  type DataTableColumn,
  type DataTableFetcher,
  type DataTableFilter,
} from '@/data-table'
import { useT } from '@/i18n'
import EmptyState from '@/layouts/components/EmptyState.vue'
import { listGroups } from '@/modules/acad/api'
import type { Group } from '@/modules/acad/types'
import { listEvaluationPeriods, listGroupEvaluations } from '../api'
import ReopenDialog from '../components/ReopenDialog.vue'
import TransitionsPanel from '../components/TransitionsPanel.vue'
import { allPages } from '../composables/allPages'
import { useEvaluationActions } from '../composables/useEvaluationActions'
import { usePermissions } from '../composables/usePermissions'
import type { EvaluationPeriod, GroupEvaluation } from '../types'

const t = useT()
const router = useRouter()
const { can } = usePermissions()
const { formatDateTime } = useDataTableFormatters()
const { selectedId, noActive, writable, readOnly } = useAcademicYear()

/** Filas actualizadas por una acción; se vacía con cada consulta. */
const updated = ref<Record<string, GroupEvaluation>>({})
const actions = useEvaluationActions((evaluation) => {
  updated.value = { ...updated.value, [evaluation.public_id]: evaluation }
})

const reopening = ref<GroupEvaluation | null>(null)
const reopenOpen = ref(false)
const logOf = ref<GroupEvaluation | null>(null)
const logOpen = ref(false)

/** Opciones de los filtros de grupo y período; cada uno solo con su permiso (`RN-CORE-62`). */
const groups = shallowRef<Group[]>([])
const periods = shallowRef<EvaluationPeriod[]>([])
const canSeeConfig = computed(() => can('configuracion_evaluacion.leer'))

watch(
  selectedId,
  async (year) => {
    groups.value = []
    periods.value = []
    updated.value = {}

    if (!year) return

    const base = { academic_year: year, per_page: 100 }

    try {
      const [nextGroups, nextPeriods] = await Promise.all([
        can('estructura_academica.leer') ? allPages((page) => listGroups({ ...base, page })) : [],
        canSeeConfig.value ? allPages((page) => listEvaluationPeriods({ ...base, page })) : [],
      ])

      if (selectedId.value !== year) return

      groups.value = nextGroups
      periods.value = nextPeriods
    } catch {
      /* sin opciones de filtro; el listado muestra su propio error */
    }
  },
  { immediate: true },
)

const filters = computed<DataTableFilter<GroupEvaluation>[]>(() => [
  {
    type: 'enum',
    id: 'status',
    labelKey: 'calif.evaluations.filters.status',
    options: ['abierta', 'cerrada'].map((value) => ({
      value,
      labelKey: `calif.evaluations.status.${value}`,
    })),
  },
  { type: 'boolean', id: 'published', labelKey: 'calif.evaluations.filters.published' },
  ...(groups.value.length > 0
    ? [
        {
          type: 'enum' as const,
          id: 'group',
          labelKey: 'calif.evaluations.filters.group',
          options: groups.value.map((group) => ({ value: group.public_id, label: group.name })),
        },
      ]
    : []),
  ...(periods.value.length > 0
    ? [
        {
          type: 'enum' as const,
          id: 'evaluation_period',
          labelKey: 'calif.evaluations.filters.period',
          options: periods.value.map((period) => ({
            value: period.public_id,
            label: period.name,
          })),
        },
      ]
    : []),
])

const columns = computed<DataTableColumn<GroupEvaluation>[]>(() => [
  {
    id: 'evaluation',
    headerKey: 'calif.evaluations.columns.evaluation',
    rowHeader: true,
    hideable: false,
    card: 'title',
  },
  {
    id: 'group_name',
    headerKey: 'calif.evaluations.columns.group',
    card: 'subtitle',
  },
  { id: 'status', headerKey: 'calif.evaluations.columns.status', card: 'field' },
  { id: 'publication', headerKey: 'calif.evaluations.columns.publication', card: 'field' },
  {
    id: 'actions',
    headerKey: 'calif.evaluations.columns.actions',
    hideable: false,
    card: 'actions',
  },
])

const fetchEvaluations: DataTableFetcher<GroupEvaluation> = async (query) => {
  const list = (value: string | undefined) => (value ? value.split(',') : undefined)
  const result = await listGroupEvaluations({
    academic_year: selectedId.value ?? '',
    status: list(query.filters.status),
    group: list(query.filters.group),
    evaluation_period: list(query.filters.evaluation_period),
    published: query.filters.published as 'true' | 'false' | undefined,
    page: query.page,
    per_page: query.per_page,
  })

  updated.value = {}

  return result
}

const current = (row: GroupEvaluation): GroupEvaluation => updated.value[row.public_id] ?? row

function canApprove(row: GroupEvaluation): boolean {
  return can('evaluacion.aprobar') && row.can_approve && writable.value
}

function canPublish(row: GroupEvaluation): boolean {
  return (
    can('evaluacion.publicar') &&
    row.status === 'cerrada' &&
    row.published_at === null &&
    writable.value
  )
}

function actionName(key: string, row: GroupEvaluation): string {
  return t(`calif.evaluations.action.${key}For`, {
    name: row.evaluation_period_name,
    group: row.group_name ?? '',
  })
}

function startReopen(row: GroupEvaluation): void {
  actions.start()
  reopening.value = row
  reopenOpen.value = true
}

function openLog(row: GroupEvaluation): void {
  logOf.value = row
  logOpen.value = true
}

const canConfigure = computed(() => can('evaluacion.crear') && canSeeConfig.value)
</script>

<template>
  <div class="mx-auto flex max-w-6xl flex-col gap-4 px-4 py-6">
    <h1 class="text-lg font-semibold">{{ t('calif.evaluations.title') }}</h1>

    <p
      v-if="readOnly"
      role="note"
      data-slot="calif-read-only"
      class="border-border bg-muted rounded-lg border px-3 py-2 text-sm"
    >
      {{ t('calif.readOnly') }}
    </p>
    <p role="status" data-testid="calif-evaluations-message" class="text-sm">
      {{ actions.message.value }}
    </p>
    <p v-if="actions.error.value" role="alert" class="text-destructive text-sm">
      {{ actions.error.value }}
      <RouterLink
        v-if="actions.notValidated.value && can('boletin.leer')"
        :to="{
          name: 'calif-report-cards',
          query: { evaluation: actions.notValidated.value.public_id },
        }"
        class="underline underline-offset-4"
      >
        {{ t('calif.evaluations.goToReportCards') }}
      </RouterLink>
    </p>

    <EmptyState v-if="noActive" :icon="TriangleAlert" :title="t('calif.noYear')" text="" />
    <DataTable
      v-else-if="selectedId"
      :key="selectedId"
      table-id="calif.group_evaluations"
      :caption="t('calif.evaluations.caption')"
      :columns="columns"
      mode="page"
      url-state
      :filters="filters"
      :fetcher="fetchEvaluations"
      :empty-title="t('calif.evaluations.empty')"
      :empty-action-label="canConfigure ? t('calif.evaluations.goToConfig') : undefined"
      :card-heading-level="2"
      @empty-action="router.push({ name: 'calif-config', query: { academic_year: selectedId } })"
    >
      <template #cell-evaluation="{ row }">
        <RouterLink
          :to="{ name: 'calif-grading', params: { id: row.public_id } }"
          class="text-primary-on-background inline-flex items-center underline-offset-4 hover:underline [@media(any-pointer:coarse)]:min-h-11"
        >
          {{
            t('calif.evaluations.name', {
              name: row.evaluation_period_name,
              kind: t(`calif.kind.${row.evaluation_period_kind}`),
            })
          }}
        </RouterLink>
      </template>
      <template #cell-status="{ row }">
        <Badge :variant="current(row).status === 'abierta' ? 'outline' : 'secondary'" class="gap-1">
          <Lock v-if="current(row).status === 'cerrada'" class="size-3.5" aria-hidden="true" />
          <CircleCheck v-else class="size-3.5" aria-hidden="true" />
          {{ t(`calif.evaluations.status.${current(row).status}`) }}
        </Badge>
      </template>
      <template #cell-publication="{ row }">
        {{
          current(row).published_at
            ? t('calif.evaluations.publishedOn', {
                date: formatDateTime(current(row).published_at!),
              })
            : t('calif.evaluations.unpublished')
        }}
      </template>
      <template #cell-actions="{ row }">
        <div class="flex flex-wrap justify-end gap-2">
          <Button
            v-if="canApprove(current(row)) && current(row).status === 'abierta'"
            type="button"
            variant="outline"
            size="sm"
            class="[@media(any-pointer:coarse)]:min-h-11"
            :disabled="actions.busy.value"
            :aria-label="actionName('close', current(row))"
            @click="actions.close(current(row))"
          >
            {{ t('calif.evaluations.action.close') }}
          </Button>
          <Button
            v-if="canApprove(current(row)) && current(row).status === 'cerrada'"
            type="button"
            variant="outline"
            size="sm"
            class="[@media(any-pointer:coarse)]:min-h-11"
            :disabled="actions.busy.value"
            :aria-label="actionName('reopen', current(row))"
            @click="startReopen(current(row))"
          >
            {{ t('calif.evaluations.action.reopen') }}
          </Button>
          <Button
            v-if="canPublish(current(row))"
            type="button"
            variant="outline"
            size="sm"
            class="[@media(any-pointer:coarse)]:min-h-11"
            :disabled="actions.busy.value"
            :aria-label="actionName('publish', current(row))"
            @click="actions.publish(current(row))"
          >
            {{ t('calif.evaluations.action.publish') }}
          </Button>
          <Button
            v-if="current(row).competencies_available && can('evaluacion_competencias.leer')"
            as-child
            variant="ghost"
            size="sm"
            class="[@media(any-pointer:coarse)]:min-h-11"
          >
            <RouterLink
              :to="{ name: 'calif-competency-results', params: { id: row.public_id } }"
              :aria-label="actionName('competencies', current(row))"
            >
              {{ t('calif.evaluations.action.competencies') }}
            </RouterLink>
          </Button>
          <Button
            v-if="can('boletin.leer')"
            as-child
            variant="ghost"
            size="sm"
            class="[@media(any-pointer:coarse)]:min-h-11"
          >
            <RouterLink
              :to="{ name: 'calif-report-cards', query: { evaluation: row.public_id } }"
              :aria-label="actionName('reportCards', current(row))"
            >
              {{ t('calif.evaluations.action.reportCards') }}
            </RouterLink>
          </Button>
          <Button
            type="button"
            variant="ghost"
            size="sm"
            class="[@media(any-pointer:coarse)]:min-h-11"
            :aria-label="actionName('log', current(row))"
            @click="openLog(current(row))"
          >
            {{ t('calif.evaluations.action.log') }}
          </Button>
        </div>
      </template>
    </DataTable>

    <ReopenDialog
      v-model:open="reopenOpen"
      :evaluation="reopening"
      @confirm="(reason) => reopening && actions.reopen(reopening, reason)"
    />
    <TransitionsPanel v-model:open="logOpen" :evaluation="logOf" />
    <ConfirmDialog
      :open="actions.confirmation.open.value"
      :request="actions.confirmation.request.value"
      @confirm="actions.confirmation.confirm"
      @cancel="actions.confirmation.cancel"
    />
  </div>
</template>
